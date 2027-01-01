<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Tenancy\CurrentShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

class AuditRecordWriter
{
    public function createAuditLog(array $attributes): AuditLog
    {
        $this->assertTransaction();

        $shopId = app(CurrentShop::class)->id();

        if ($shopId === null) {
            throw new LogicException('A current shop context is required for tenant audit records.');
        }

        if (isset($attributes['shop_id']) && (int) $attributes['shop_id'] !== $shopId) {
            throw new LogicException('An audit record cannot be created for another shop.');
        }

        $attributes['shop_id'] = $shopId;

        foreach (['old_values', 'new_values'] as $column) {
            if (isset($attributes[$column]) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_THROW_ON_ERROR);
            }
        }

        $id = (int) DB::table('audit_logs')->insertGetId($attributes);

        app(AuditIntegrityChain::class)->append('audit_logs', $id);

        return AuditLog::withoutGlobalScopes()->findOrFail($id);
    }

    public function createUserAuditLog(array $attributes): int
    {
        return $this->insertAndChain('user_audit_logs', $attributes);
    }

    public function recordPlatformAdminEvent(
        Request $request,
        string $event,
        ?int $userId = null,
        array $metadata = [],
    ): void {
        DB::transaction(function () use ($request, $event, $userId, $metadata): void {
            $this->insertAndChain('platform_admin_audit_events', [
                'user_id' => $userId,
                'event' => $event,
                'ip_hash' => $request->ip() ? hash('sha256', (string) $request->ip()) : null,
                'user_agent_hash' => $request->userAgent() ? hash('sha256', (string) $request->userAgent()) : null,
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });
    }

    private function insertAndChain(string $table, array $attributes): int
    {
        $this->assertTransaction();

        $id = (int) DB::table($table)->insertGetId($attributes);
        app(AuditIntegrityChain::class)->append($table, $id);

        return $id;
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Audit records must be written inside the business database transaction.');
        }
    }
}
