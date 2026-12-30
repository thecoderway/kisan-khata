<?php

namespace App\Modules\Inventory\Application;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditIntegrityChain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class InventoryAudit
{
    public function record(
        User $actor,
        string $action,
        Model $entity,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        DB::transaction(function () use ($actor, $action, $entity, $oldValues, $newValues, $ipAddress, $userAgent): void {
            $audit = AuditLog::create([
                'user_id' => $actor->getKey(),
                'action' => $action,
                'entity_type' => 'inventory.'.class_basename($entity),
                'entity_id' => $entity->getKey(),
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
            ]);

            app(AuditIntegrityChain::class)->append('audit_logs', (int) $audit->getKey());
        });
    }
}
