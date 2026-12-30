<?php

namespace Tests\Feature\Security;

use App\Models\Shop;
use App\Models\User;
use App\Support\AuditIntegrityChain;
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

    public function test_chain_entries_cannot_be_appended_outside_a_transaction(): void
    {
        [$shop, $actor] = $this->shopAndActor();

        $id = DB::table('audit_logs')->insertGetId([
            'shop_id' => $shop->id,
            'user_id' => $actor->id,
            'action' => 'security.transaction_required',
            'entity_type' => 'test',
            'entity_id' => 12,
            'created_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);

        app(AuditIntegrityChain::class)->append('audit_logs', $id);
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
