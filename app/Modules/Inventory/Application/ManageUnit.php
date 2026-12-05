<?php

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageUnit
{
    public function createCustom(User $actor, array $data, ?string $ip, ?string $agent): Unit
    {
        return DB::transaction(function () use ($actor, $data, $ip, $agent): Unit {
            $unit = new Unit;
            $unit->fill([
                'name' => trim($data['name']),
                'unit_code' => trim($data['unit_code']),
                'unit_group' => $data['unit_group'] ?? 'custom',
            ]);
            $unit->forceFill([
                'is_standard' => false,
                'is_active' => true,
                'created_by' => $actor->getKey(),
            ]);
            $unit->save();

            app(InventoryAudit::class)->record(
                $actor, 'inventory.unit.created', $unit, null,
                $unit->only(['name', 'unit_code', 'unit_group', 'is_standard', 'is_active']),
                $ip, $agent,
            );

            return $unit;
        });
    }

    public function update(User $actor, Unit $unit, array $data, ?string $ip, ?string $agent): Unit
    {
        return DB::transaction(function () use ($actor, $unit, $data, $ip, $agent): Unit {
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->getKey());
            $old = $unit->only(['name', 'unit_code', 'unit_group']);
            if (array_key_exists('unit_code', $data)
                && $data['unit_code'] !== $unit->unit_code
                && $unit->products()->exists()) {
                throw ValidationException::withMessages([
                    'unit_code' => 'इस इकाई का उपयोग उत्पादों में हो रहा है; इसका Short Code नहीं बदला जा सकता।',
                ]);
            }

            $unit->fill(array_intersect_key($data, array_flip(['name', 'unit_code', 'unit_group'])));
            $dirty = array_keys($unit->getDirty());

            if ($dirty === []) {
                return $unit;
            }

            $before = array_intersect_key($old, array_flip($dirty));
            $after = $unit->only($dirty);
            $unit->forceFill(['updated_by' => $actor->getKey()]);
            $unit->save();

            app(InventoryAudit::class)->record(
                $actor, 'inventory.unit.updated', $unit, $before, $after, $ip, $agent,
            );

            return $unit->refresh();
        });
    }

    public function setActive(User $actor, Unit $unit, bool $active, ?string $ip, ?string $agent): Unit
    {
        return DB::transaction(function () use ($actor, $unit, $active, $ip, $agent): Unit {
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->getKey());

            if ($unit->is_active === $active) {
                return $unit;
            }

            $old = ['is_active' => $unit->is_active];
            $unit->forceFill(['is_active' => $active, 'updated_by' => $actor->getKey()]);
            $unit->save();

            app(InventoryAudit::class)->record(
                $actor, $active ? 'inventory.unit.activated' : 'inventory.unit.deactivated',
                $unit, $old, ['is_active' => $active], $ip, $agent,
            );

            return $unit;
        });
    }
}
