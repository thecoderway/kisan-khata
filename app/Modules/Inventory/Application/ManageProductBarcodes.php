<?php

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBarcode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageProductBarcodes
{
    public function add(User $actor, Product $product, array $data, ?string $ip, ?string $agent): ProductBarcode
    {
        try {
            return DB::transaction(function () use ($actor, $product, $data, $ip, $agent): ProductBarcode {
                $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

                if ($product->is_active === false) {
                    throw ValidationException::withMessages(['barcode' => 'निष्क्रिय उत्पाद में बारकोड नहीं जोड़ा जा सकता।']);
                }

                $value = trim($data['barcode_value']);
                $count = ProductBarcode::query()->where('product_id', $product->getKey())->whereNull('removed_at')->count();

                if ($count >= 100) {
                    throw ValidationException::withMessages(['barcode_value' => 'एक उत्पाद में अधिकतम 100 बारकोड जोड़े जा सकते हैं।']);
                }

                $barcode = new ProductBarcode;
                $barcode->forceFill([
                    'product_id' => $product->getKey(),
                    'barcode_value' => $value,
                    'normalized_value' => $value,
                    'active_barcode_value' => $value,
                    'symbology' => $data['symbology'] ?? null,
                ]);
                $barcode->forceFill(['created_by' => $actor->getKey()]);
                $barcode->save();

                app(InventoryAudit::class)->record(
                    $actor, 'inventory.barcode.added', $barcode, null,
                    [
                        'product_id' => $product->getKey(),
                        'barcode_value' => $value,
                        'symbology' => $barcode->symbology,
                    ],
                    $ip, $agent,
                );

                return $barcode;
            }, 3);
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'duplicate')) {
                throw ValidationException::withMessages([
                    'barcode_value' => 'यह बारकोड इस दुकान के किसी अन्य उत्पाद में पहले से दर्ज है।',
                ]);
            }

            throw $exception;
        }
    }

    public function remove(
        User $actor,
        Product $product,
        ProductBarcode $barcode,
        ?string $ip,
        ?string $agent,
    ): void {
        DB::transaction(function () use ($actor, $product, $barcode, $ip, $agent): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());
            $barcode = ProductBarcode::query()
                ->where('product_id', $product->getKey())
                ->lockForUpdate()
                ->findOrFail($barcode->getKey());

            $old = [
                'product_id' => $product->getKey(),
                'barcode_value' => $barcode->barcode_value,
                'symbology' => $barcode->symbology,
                'removed_at' => null,
            ];
            $barcode->forceFill(['removed_at' => now(), 'active_barcode_value' => null]);
            $barcode->save();

            app(InventoryAudit::class)->record(
                $actor, 'inventory.barcode.removed', $barcode,
                $old,
                [
                    'product_id' => $product->getKey(),
                    'barcode_value' => $barcode->barcode_value,
                    'symbology' => $barcode->symbology,
                    'removed_at' => $barcode->removed_at?->toISOString(),
                ],
                $ip, $agent,
            );
        }, 3);
    }
}
