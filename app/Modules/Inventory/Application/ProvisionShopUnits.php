<?php

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\StandardUnitCatalogue;
use Illuminate\Support\Facades\DB;

class ProvisionShopUnits
{
    public function forShop(int $shopId): void
    {
        $now = now();

        $rows = array_map(
            static fn (array $unit): array => [
                'shop_id' => $shopId,
                'name' => $unit['name'],
                'unit_code' => $unit['unit_code'],
                'unit_group' => $unit['unit_group'],
                'is_standard' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            StandardUnitCatalogue::all(),
        );

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('units')->insertOrIgnore($chunk);
        }
    }
}
