<?php

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\ProductCategory;
use Illuminate\Support\Facades\DB;

class ManageCategory
{
    public function create(User $actor, array $data, ?string $ip, ?string $agent): ProductCategory
    {
        return DB::transaction(function () use ($actor, $data, $ip, $agent): ProductCategory {
            $category = new ProductCategory;
            $category->name = trim($data['name']);
            $category->forceFill(['created_by' => $actor->getKey(), 'is_active' => true]);
            $category->save();

            app(InventoryAudit::class)->record(
                $actor, 'inventory.category.created', $category, null,
                ['name' => $category->name, 'is_active' => true], $ip, $agent,
            );

            return $category;
        });
    }

    public function update(User $actor, ProductCategory $category, array $data, ?string $ip, ?string $agent): ProductCategory
    {
        return DB::transaction(function () use ($actor, $category, $data, $ip, $agent): ProductCategory {
            $category = ProductCategory::query()->lockForUpdate()->findOrFail($category->getKey());
            $old = ['name' => $category->name];
            $category->name = trim($data['name']);

            if (! $category->isDirty('name')) {
                return $category;
            }

            $category->forceFill(['updated_by' => $actor->getKey()]);
            $category->save();
            app(InventoryAudit::class)->record(
                $actor, 'inventory.category.updated', $category, $old,
                ['name' => $category->name], $ip, $agent,
            );

            return $category->refresh();
        });
    }

    public function setActive(User $actor, ProductCategory $category, bool $active, ?string $ip, ?string $agent): ProductCategory
    {
        return DB::transaction(function () use ($actor, $category, $active, $ip, $agent): ProductCategory {
            $category = ProductCategory::query()->lockForUpdate()->findOrFail($category->getKey());

            if ($category->is_active === $active) {
                return $category;
            }

            $old = ['is_active' => $category->is_active];
            $category->forceFill(['is_active' => $active, 'updated_by' => $actor->getKey()]);
            $category->save();
            app(InventoryAudit::class)->record(
                $actor, $active ? 'inventory.category.activated' : 'inventory.category.deactivated',
                $category, $old, ['is_active' => $active], $ip, $agent,
            );

            return $category;
        });
    }
}
