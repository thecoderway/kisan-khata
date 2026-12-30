<?php

namespace Tests\Feature\Security;

use App\Models\Shop;
use App\Models\User;
use App\Support\AuditIntegrityChain;
use App\Support\PlatformAdminAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
