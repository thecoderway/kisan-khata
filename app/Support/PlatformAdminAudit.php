<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PlatformAdminAudit
{
    public static function record(Request $request, string $event, ?int $userId = null, array $metadata = []): void
    {
        try {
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
        } catch (Throwable $exception) {
            Log::critical('Platform admin audit event could not be persisted', [
                'event' => $event,
                'user_id' => $userId,
                'exception' => $exception::class,
            ]);
        }
    }
}
