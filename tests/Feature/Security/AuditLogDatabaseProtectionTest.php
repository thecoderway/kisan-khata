<?php

namespace Tests\\Feature\\Security;

use App\\Models\\Shop;
use App\\Models\\User;
use Illuminate\\Database\\QueryException;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

class AuditLogDatabaseProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_rejects_updates_to_all_audit_tables(): void
    {
        foreach ($this->auditRows() as [$table, $id]) {
            try {
                DB::table($table)->where('id', $id)->update(['created_at' => now()->subDay()]);
                $this->fail("Database unexpectedly allowed an UPDATE on {$table}.");
            } catch (QueryException $exception) {
                $this->assertStringContainsString('Audit records are append-only', $exception->getMessage());
            }
        }
    }

    public function test_database_rejects_deletes_from_all_audit_tables(): void
    {
        foreach ($this->auditRows() as [$table, $id]) {
            try {
                DB::table($table)->where('id', $id)->delete();
                $this->fail("Database unexpectedly allowed a DELETE on {$table}.");
            } catch (QueryException $exception) {
                $this->assertStringContainsString('Audit records are append-only', $exception->getMessage());
            }
        }
    }

    public function test_platform_admin_audit_event_prevents_user_deletion(): void
    {
        $user = User::factory()->create();

        DB::table('platform_admin_audit_events')->insert([
            'user_id' => $user->id,
            'event' => 'security.test',
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('users')->where('id', $user->id)->delete();
    }

    /**
     * @return array<int, array{0: string, 1: int}>
     */
    private function auditRows(): array
    {
        $shop = Shop::factory()->create();
        $actor = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER]);
        $target = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF]);

        $auditId = DB::table('audit_logs')->insertGetId([
            'shop_id' => $shop->id,
            'user_id' => $actor->id,
            'action' => 'security.test',
            'entity_type' => 'test',
            'entity_id' => 1,
            'created_at' => now(),
        ]);

        $userAuditId = DB::table('user_audit_logs')->insertGetId([
            'shop_id' => $shop->id,
            'actor_user_id' => $actor->id,
            'target_user_id' => $target->id,
            'action' => 'security.test',
            'created_at' => now(),
        ]);

        $platformAuditId = DB::table('platform_admin_audit_events')->insertGetId([
            'user_id' => $actor->id,
            'event' => 'security.test',
            'metadata' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return [
            ['audit_logs', $auditId],
            ['user_audit_logs', $userAuditId],
            ['platform_admin_audit_events', $platformAuditId],
        ];
    }
}
