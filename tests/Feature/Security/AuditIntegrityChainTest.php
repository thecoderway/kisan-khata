<?php

namespace Tests\Feature\Security;

use App\Jobs\StampAuditIntegrityCheckpoint;
use App\Models\AuditIntegrityCheckpoint;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use App\Models\UserAuditLog;
use App\Support\AuditIntegrityChain;
use App\Support\AuditRecordWriter;
use App\Support\PlatformAdminAudit;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class AuditIntegrityChainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'audit_integrity.hmac_key' => 'test-only-audit-hmac-key-with-at-least-32-characters',
            'audit_integrity.key_version' => 'v1',
            'audit_integrity.keys' => [],
        ]);
    }

    public function test_audit_record_and_chain_entry_are_verified_together(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'security.test',
                'entity_type' => 'test',
                'entity_id' => 10,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', $id);
        });

        $this->assertSame([
            'valid' => true,
            'sequence' => 1,
            'reason' => null,
        ], app(AuditIntegrityChain::class)->verify());
    }

    public function test_application_audit_writes_use_the_centralized_writer(): void
    {
        $writerPath = app_path('Support/AuditRecordWriter.php');
        $violations = [];

        foreach (File::allFiles(app_path()) as $file) {
            $path = $file->getPathname();

            if ($path === $writerPath || $file->getExtension() !== 'php') {
                continue;
            }

            $source = $file->getContents();
            $patterns = [
                // Eloquent model creation bypasses the central writer.
                '/(?:AuditLog|UserAuditLog)::(?:query\\(\\)->)?(?:create|forceCreate|insert|insertGetId|insertOrIgnore|upsert)\\s*\\(/',
                '/new\\s+(?:AuditLog|UserAuditLog)\\b/',
                // Query-builder writes, including bulk/idempotent variants.
                "/(?:DB::table|->table)\\(\\s*['\"](?:audit_logs|user_audit_logs|platform_admin_audit_events)['\"]\\s*\\)->(?:insert|insertGetId|insertOrIgnore|insertUsing|updateOrInsert|upsert|update|delete|truncate)\\s*\\(/",
                // Raw SQL must not write audit source tables outside the writer.
                "/(?:DB::statement|DB::unprepared)\\s*\\(\\s*['\"][^'\"]*\\b(?:INSERT\\s+INTO|REPLACE\\s+INTO|UPDATE|DELETE\\s+FROM|TRUNCATE\\s+TABLE)\\s+(?:\\w+\\.)?(?:audit_logs|user_audit_logs|platform_admin_audit_events)\\b/i",
            ];

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $source) === 1) {
                    $violations[] = str_replace(base_path().'/', '', $path);
                    break;
                }
            }
        }

        $this->assertSame([], $violations, 'Audit source writes must use AuditRecordWriter: '.implode(', ', $violations));
    }

    public function test_audit_log_eloquent_insert_methods_cannot_bypass_the_central_writer(): void
    {
        $this->expectException(LogicException::class);

        AuditLog::query()->insert([
            'shop_id' => 1,
            'action' => 'security.direct_insert',
            'entity_type' => 'test',
            'entity_id' => 1,
            'created_at' => now(),
        ]);
    }

    public function test_user_audit_log_eloquent_insert_methods_cannot_bypass_the_central_writer(): void
    {
        $this->expectException(LogicException::class);

        UserAuditLog::query()->insertGetId([
            'shop_id' => 1,
            'action' => 'security.direct_insert',
            'created_at' => now(),
        ]);
    }

    public function test_central_writer_persists_and_chains_audit_records_atomically(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        $currentShop = app(CurrentShop::class);
        $currentShop->set($shop);

        try {
            DB::transaction(function () use ($actor): void {
                app(AuditRecordWriter::class)->createAuditLog([
                    'user_id' => $actor->id,
                    'action' => 'security.central_writer',
                    'entity_type' => 'test',
                    'entity_id' => 25,
                    'created_at' => now(),
                ]);
            });
        } finally {
            $currentShop->clear();
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'security.central_writer']);
        $this->assertDatabaseCount('audit_integrity_entries', 1);
        $this->assertTrue(app(AuditIntegrityChain::class)->verify()['valid']);
    }

    public function test_central_writer_refuses_audit_writes_outside_a_transaction(): void
    {
        $this->expectException(LogicException::class);

        app(AuditRecordWriter::class)->createAuditLog([
            'action' => 'security.outside_transaction',
            'entity_type' => 'test',
            'entity_id' => 26,
            'created_at' => now(),
        ]);
    }

    public function test_user_audit_record_is_included_in_the_global_chain(): void
    {
        [$shop, $actor] = $this->shopAndActor();
        $target = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_STAFF,
        ]);

        DB::transaction(function () use ($shop, $actor, $target): void {
            $id = DB::table('user_audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'actor_user_id' => $actor->id,
                'target_user_id' => $target->id,
                'action' => 'staff.created',
                'old_values' => null,
                'new_values' => json_encode(['role' => User::ROLE_STAFF]),
                'reason' => null,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('user_audit_logs', $id);
        });

        $this->assertSame([
            'valid' => true,
            'sequence' => 1,
            'reason' => null,
        ], app(AuditIntegrityChain::class)->verify());
    }

    public function test_chain_verification_supports_hmac_key_rotation(): void
    {
        [$shop, $actor] = $this->shopAndActor();
        $oldKey = 'test-only-audit-hmac-key-with-at-least-32-characters';
        $newKey = 'rotated-test-audit-hmac-key-with-at-least-32-characters';

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'security.before_rotation',
                'entity_type' => 'test',
                'entity_id' => 20,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', $id);
        });

        config([
            'audit_integrity.hmac_key' => $newKey,
            'audit_integrity.key_version' => 'v2',
            'audit_integrity.keys' => ['v1' => $oldKey],
        ]);

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'security.after_rotation',
                'entity_type' => 'test',
                'entity_id' => 21,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', $id);
        });

        $this->assertSame([
            'valid' => true,
            'sequence' => 2,
            'reason' => null,
        ], app(AuditIntegrityChain::class)->verify());
    }

    public function test_verification_detects_a_modified_chain_head(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'security.head_check',
                'entity_type' => 'test',
                'entity_id' => 22,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', $id);
        });

        DB::table('audit_integrity_heads')->where('id', 1)->update([
            'last_hash' => str_repeat('a', 64),
        ]);

        $result = app(AuditIntegrityChain::class)->verify();

        $this->assertFalse($result['valid']);
        $this->assertSame('chain_head_mismatch', $result['reason']);
    }

    public function test_appending_the_same_audit_source_twice_is_idempotent(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'security.idempotent',
                'entity_type' => 'test',
                'entity_id' => 23,
                'created_at' => now(),
            ]);

            $chain = app(AuditIntegrityChain::class);
            $chain->append('audit_logs', $id);
            $chain->append('audit_logs', $id);
        });

        $this->assertDatabaseCount('audit_integrity_entries', 1);
        $this->assertSame([
            'valid' => true,
            'sequence' => 1,
            'reason' => null,
        ], app(AuditIntegrityChain::class)->verify());
    }

    public function test_platform_admin_audit_successfully_appends_to_the_global_chain(): void
    {
        PlatformAdminAudit::record(
            request(),
            'security.test_success',
        );

        $this->assertDatabaseCount('platform_admin_audit_events', 1);
        $this->assertDatabaseCount('audit_integrity_entries', 1);
        $this->assertSame([
            'valid' => true,
            'sequence' => 1,
            'reason' => null,
        ], app(AuditIntegrityChain::class)->verify());
    }

    public function test_verification_rejects_a_missing_historical_hmac_key(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'security.historical_key',
                'entity_type' => 'test',
                'entity_id' => 24,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', $id);
        });

        config([
            'audit_integrity.hmac_key' => 'rotated-test-audit-hmac-key-with-at-least-32-characters',
            'audit_integrity.key_version' => 'v2',
            'audit_integrity.keys' => [],
        ]);

        $result = app(AuditIntegrityChain::class)->verify();

        $this->assertFalse($result['valid']);
        $this->assertSame('unsupported_key_version', $result['reason']);
    }

    public function test_checkpoint_command_stores_only_minimal_data_and_queues_stamping(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        DB::transaction(function () use ($shop, $actor): void {
            $id = DB::table('audit_logs')->insertGetId([
                'shop_id' => $shop->id,
                'user_id' => $actor->id,
                'action' => 'private.customer.payment',
                'entity_type' => 'customer',
                'entity_id' => 987,
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', $id);
        });

        config([
            'audit_integrity.anchoring.enabled' => true,
            'audit_integrity.anchoring.disk' => 'audit_proofs',
            'audit_integrity.anchoring.path' => 'test-checkpoints',
            'audit_integrity.anchoring.application_id' => 'test-app',
        ]);

        Storage::fake('audit_proofs');
        Queue::fake();

        $this->artisan('audit:integrity-checkpoint')->assertExitCode(0);
        $this->artisan('audit:integrity-checkpoint')->assertExitCode(0);

        $this->assertDatabaseCount('audit_integrity_checkpoints', 1);

        $checkpoint = AuditIntegrityCheckpoint::query()->firstOrFail();
        $document = Storage::disk('audit_proofs')->get($checkpoint->document_path);
        $payload = json_decode($document, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(hash('sha256', $document), $checkpoint->checkpoint_hash);
        $this->assertSame([
            'application',
            'sequence',
            'head_hash',
            'key_version',
            'created_at',
        ], array_keys($payload));
        $this->assertStringNotContainsString('private.customer.payment', $document);
        $this->assertStringNotContainsString('987', $document);

        Queue::assertPushed(StampAuditIntegrityCheckpoint::class, 2);
    }

    public function test_proof_upgrade_does_not_mark_checkpoint_verified_without_a_bitcoin_node(): void
    {
        Storage::fake('audit_proofs');
        $document = json_encode(['application' => 'test', 'sequence' => 1], JSON_THROW_ON_ERROR);
        Storage::disk('audit_proofs')->put('test-checkpoints/1.json', $document);
        Storage::disk('audit_proofs')->put('test-checkpoints/1.ots', 'fake-proof');

        $checkpoint = AuditIntegrityCheckpoint::query()->create([
            'sequence' => 1,
            'head_hash' => str_repeat('a', 64),
            'checkpoint_hash' => hash('sha256', $document),
            'key_version' => 'v1',
            'document_path' => 'test-checkpoints/1.json',
            'proof_path' => 'test-checkpoints/1.ots',
            'status' => 'submitted',
        ]);

        $directory = storage_path('app/audit-integrity-test-bin');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $marker = $directory.'/calls';
        $binary = $directory.'/ots';
        file_put_contents($binary, "#!/bin/sh\nprintf '%s\\n' \"$1\" >> ".escapeshellarg($marker)."\nexit 0\n");
        chmod($binary, 0700);

        config([
            'audit_integrity.anchoring.enabled' => true,
            'audit_integrity.anchoring.disk' => 'audit_proofs',
            'audit_integrity.anchoring.ots_binary' => $binary,
            'audit_integrity.anchoring.bitcoin_node' => null,
        ]);

        try {
            $this->artisan('audit:integrity-upgrade-proofs')->assertExitCode(0);

            $this->assertSame('upgrade', trim((string) file_get_contents($marker)));
            $this->assertSame('submitted', $checkpoint->fresh()->status);
            $this->assertNull($checkpoint->fresh()->upgraded_at);
        } finally {
            @unlink($marker);
            @unlink($binary);
            @rmdir($directory);
        }
    }

    public function test_proof_upgrade_requires_bitcoin_verification_output_before_marking_upgraded(): void
    {
        Storage::fake('audit_proofs');
        $document = json_encode(['application' => 'test', 'sequence' => 2], JSON_THROW_ON_ERROR);
        Storage::disk('audit_proofs')->put('test-checkpoints/2.json', $document);
        Storage::disk('audit_proofs')->put('test-checkpoints/2.ots', 'fake-proof');

        $checkpoint = AuditIntegrityCheckpoint::query()->create([
            'sequence' => 2,
            'head_hash' => str_repeat('b', 64),
            'checkpoint_hash' => hash('sha256', $document),
            'key_version' => 'v1',
            'document_path' => 'test-checkpoints/2.json',
            'proof_path' => 'test-checkpoints/2.ots',
            'status' => 'submitted',
        ]);

        $directory = storage_path('app/audit-integrity-test-bin');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $binary = $directory.'/ots';
        file_put_contents(
            $binary,
            <<<'SH'
#!/bin/sh
if [ "$1" = "upgrade" ]; then
    exit 0
fi

if [ "$1" = "--bitcoin-node" ] && [ "$2" = "http://127.0.0.1:8332" ] && [ "$3" = "verify" ] && [ -n "$4" ]; then
    echo 'Success! Bitcoin block 123 attests existence' >&2
    exit 0
fi

echo 'Unexpected OpenTimestamps command arguments' >&2
exit 2
SH,
        );
        chmod($binary, 0700);

        config([
            'audit_integrity.anchoring.enabled' => true,
            'audit_integrity.anchoring.disk' => 'audit_proofs',
            'audit_integrity.anchoring.ots_binary' => $binary,
            'audit_integrity.anchoring.bitcoin_node' => 'http://127.0.0.1:8332',
        ]);

        try {
            $this->artisan('audit:integrity-upgrade-proofs')->assertExitCode(0);

            $this->assertSame('upgraded', $checkpoint->fresh()->status);
            $this->assertNotNull($checkpoint->fresh()->upgraded_at);
            $this->assertNull($checkpoint->fresh()->last_error);
        } finally {
            @unlink($binary);
            @rmdir($directory);
        }
    }

    public function test_checkpoint_command_does_not_queue_when_external_anchoring_is_disabled(): void
    {
        config(['audit_integrity.anchoring.enabled' => false]);
        Queue::fake();

        $this->artisan('audit:integrity-checkpoint')->assertExitCode(0);

        $this->assertDatabaseCount('audit_integrity_checkpoints', 0);
        Queue::assertNothingPushed();
    }

    public function test_missing_hmac_key_rolls_back_the_source_audit_record(): void
    {
        [$shop, $actor] = $this->shopAndActor();
        config(['audit_integrity.hmac_key' => null]);

        try {
            DB::transaction(function () use ($shop, $actor): void {
                $id = DB::table('audit_logs')->insertGetId([
                    'shop_id' => $shop->id,
                    'user_id' => $actor->id,
                    'action' => 'security.key_missing',
                    'entity_type' => 'test',
                    'entity_id' => 12,
                    'created_at' => now(),
                ]);

                app(AuditIntegrityChain::class)->append('audit_logs', $id);
            });

            $this->fail('Appending without an HMAC key should fail.');
        } catch (RuntimeException) {
            $this->assertDatabaseMissing('audit_logs', [
                'action' => 'security.key_missing',
                'entity_id' => 12,
            ]);
        }
    }

    public function test_verification_detects_an_untracked_audit_record(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        DB::table('audit_logs')->insert([
            'shop_id' => $shop->id,
            'user_id' => $actor->id,
            'action' => 'security.untracked',
            'entity_type' => 'test',
            'entity_id' => 11,
            'created_at' => now(),
        ]);

        $result = app(AuditIntegrityChain::class)->verify();

        $this->assertFalse($result['valid']);
        $this->assertSame('untracked_source_records', $result['reason']);
    }

    public function test_chain_rejects_unsupported_source_tables(): void
    {
        $this->expectException(RuntimeException::class);

        app(AuditIntegrityChain::class)->append('users', 1);
    }

    public function test_platform_admin_audit_fails_closed_and_rolls_back_when_chain_key_is_missing(): void
    {
        config(['audit_integrity.hmac_key' => null]);

        $this->expectException(RuntimeException::class);

        try {
            PlatformAdminAudit::record(
                request(),
                'security.test_failure',
            );
        } finally {
            $this->assertDatabaseMissing('platform_admin_audit_events', [
                'event' => 'security.test_failure',
            ]);
        }
    }

    /**
     * @return array{Shop, User}
     */
    private function shopAndActor(): array
    {
        $shop = Shop::factory()->create();
        $actor = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
        ]);

        return [$shop, $actor];
    }
}
