<?php

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductCategory;
use App\Modules\Inventory\Domain\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveProduct
{
    private const AUDITED_FIELDS = [
        'category_id', 'unit_id', 'product_code', 'name', 'selling_price',
        'minimum_stock_qty', 'expiry_applicable', 'expiry_alert_days', 'is_active',
    ];

    public function create(User $actor, array $data, ?string $ip, ?string $agent): Product
    {
        return DB::transaction(function () use ($actor, $data, $ip, $agent): Product {
            $this->assertReferences($data, null);
            $product = new Product;
            $product->fill($this->normalize($data));
            $product->forceFill([
                'created_by' => $actor->getKey(),
                'is_active' => $data['is_active'] ?? true,
            ]);
            $product->save();

            app(InventoryAudit::class)->record(
                $actor, 'inventory.product.created', $product, null,
                $product->only(self::AUDITED_FIELDS), $ip, $agent,
            );

            return $product->load(['unit', 'category', 'barcodes']);
        });
    }

    public function update(User $actor, Product $product, array $data, ?string $ip, ?string $agent): Product
    {
        return DB::transaction(function () use ($actor, $product, $data, $ip, $agent): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());
            $this->assertReferences($data, $product);
            $this->assertStockHistoryAllowsChanges($product, $data);
            $old = $product->only(self::AUDITED_FIELDS);
            $product->fill($this->normalize($data));
            $dirty = array_keys(array_intersect_key($product->getDirty(), array_flip(self::AUDITED_FIELDS)));

            if ($dirty === []) {
                return $product->load(['unit', 'category', 'barcodes']);
            }

            $before = array_intersect_key($old, array_flip($dirty));
            $after = $product->only($dirty);
            $product->forceFill(['updated_by' => $actor->getKey()]);
            $product->save();

            app(InventoryAudit::class)->record(
                $actor, 'inventory.product.updated', $product, $before, $after, $ip, $agent,
            );

            return $product->refresh()->load(['unit', 'category', 'barcodes']);
        });
    }

    public function setActive(User $actor, Product $product, bool $active, ?string $ip, ?string $agent): Product
    {
        return DB::transaction(function () use ($actor, $product, $active, $ip, $agent): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            if ($product->is_active === $active) {
                return $product;
            }

            if (! $active && DB::table('product_batches')
                ->where('shop_id', $product->shop_id)
                ->where('product_id', $product->id)
                ->where('remaining_qty', '>', 0)
                ->exists()) {
                throw ValidationException::withMessages([
                    'is_active' => 'मौजूदा stock शून्य किए बिना product निष्क्रिय नहीं किया जा सकता।',
                ]);
            }

            $old = ['is_active' => $product->is_active];
            $product->forceFill(['is_active' => $active, 'updated_by' => $actor->getKey()]);
            $product->save();

            app(InventoryAudit::class)->record(
                $actor,
                $active ? 'inventory.product.activated' : 'inventory.product.deactivated',
                $product, $old, ['is_active' => $active], $ip, $agent,
            );

            return $product;
        });
    }

    private function assertStockHistoryAllowsChanges(Product $product, array $data): void
    {
        $hasBatches = DB::table('product_batches')
            ->where('shop_id', $product->shop_id)
            ->where('product_id', $product->id)
            ->exists();

        if (! $hasBatches) {
            return;
        }

        if (array_key_exists('unit_id', $data) && (int) $data['unit_id'] !== (int) $product->unit_id) {
            throw ValidationException::withMessages([
                'unit_id' => 'Stock history बनने के बाद product की इकाई नहीं बदली जा सकती।',
            ]);
        }

        if (array_key_exists('expiry_applicable', $data)
            && (bool) $data['expiry_applicable'] !== (bool) $product->expiry_applicable) {
            throw ValidationException::withMessages([
                'expiry_applicable' => 'Batch history बनने के बाद expiry tracking setting नहीं बदली जा सकती।',
            ]);
        }
    }

    private function normalize(array $data): array
    {
        if (array_key_exists('product_code', $data)) {
            $data['product_code'] = trim((string) ($data['product_code'] ?? '')) ?: null;
        }

        return $data;
    }

    private function assertReferences(array $data, ?Product $existing): void
    {
        if (array_key_exists('unit_id', $data)) {
            $unit = Unit::query()->find($data['unit_id']);

            if (! $unit || (! $unit->is_active && (int) $existing?->unit_id !== (int) $unit?->getKey())) {
                throw ValidationException::withMessages(['unit_id' => 'कृपया उपलब्ध इकाई चुनें।']);
            }
        }

        if (array_key_exists('category_id', $data) && $data['category_id'] !== null) {
            $category = ProductCategory::query()->find($data['category_id']);

            if (! $category || (! $category->is_active && (int) $existing?->category_id !== (int) $category?->getKey())) {
                throw ValidationException::withMessages(['category_id' => 'कृपया उपलब्ध श्रेणी चुनें।']);
            }
        }
    }
}
