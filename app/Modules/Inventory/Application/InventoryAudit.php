<?php

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Support\AuditRecordWriter;
use Illuminate\Database\Eloquent\Model;

class InventoryAudit
{
    public function __construct(private readonly AuditRecordWriter $auditWriter) {}

    public function record(
        User $actor,
        string $action,
        Model $entity,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $this->auditWriter->createAuditLog([
            'user_id' => $actor->getKey(),
            'action' => $action,
            'entity_type' => 'inventory.'.class_basename($entity),
            'entity_id' => $entity->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }
}
