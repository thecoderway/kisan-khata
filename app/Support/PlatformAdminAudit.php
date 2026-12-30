<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformAdminAudit
{
    public static function record(Request $request, string $event, ?int $userId = null, array $metadata = []): void
    {
        DB::transaction(function () use ($request, $event, $userId, $metadata): void {
            $id = DB::table('platform_admin_audit_events')->insertGetId([
                'user_id' => $userId,
                'event' => $event,
                'ip_hash' => $request->ip() ? hash('sha256', (string) $request->ip()) : null,
                'user_agent_hash' => $request->userAgent() ? hash('sha256', (string) $request->userAgent()) : null,
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            app(AuditIntegrityChain::class)->append('platform_admin_audit_events', (int) $id);
        });
    }
}
