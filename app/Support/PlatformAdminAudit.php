<?php

namespace App\Support;

use Illuminate\Http\Request;

class PlatformAdminAudit
{
    public static function record(Request $request, string $event, ?int $userId = null, array $metadata = []): void
    {
        app(AuditRecordWriter::class)->recordPlatformAdminEvent($request, $event, $userId, $metadata);
    }
}
