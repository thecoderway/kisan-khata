<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\PurchaseTaxCalculator;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class PurchasePostingService
{
    public function __construct(
        private readonly StockMovementPostingService $movements,
        private readonly PurchaseTaxCalculator $taxCalculator,
    ) {}

    public function post(int $purchaseId, int $actorId): Purchase
    {
        return DB::transaction(function () use ($purchaseId, $actorId): Purchase {
            $purchase = Purchase::query()
                ->whereKey($purchaseId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($purchase->status === Purchase::STATUS_POSTED) {
                return $purchase->load('items');
            }

            if ($purchase->status !== Purchase::STATUS_DRAFT) {
                throw new LogicException('Only draft purchases can be posted.');
            }

            $itcEligible = (bool) ($purchase->itc_eligible ?? false);
            $this->taxCalculator->recalculate($purchase, $itcEligible);
            $items = $purchase->items()->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Purchase में कम-से-कम एक item होना आवश्यक है।',
                ]);
            }

            $productIds = $items->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw new LogicException('A purchase item references a product outside the current shop.');
            }

            $shop = app(CurrentShop::class)->require();
            $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
            $effectiveAt = CarbonImmutable::parse($purchase->purchase_date->toDateString(), $timezone)->startOfDay();

            foreach ($items as $item) {
                $product = $products->get((int) $item->product_id);

                if ($product === null || $product->is_active !== true) {
                    throw ValidationException::withMessages([
                        'items' => 'निष्क्रिय product की purchase post नहीं की जा सकती।',
                    ]);
                }

                $quantity = (string) $item->getRawOriginal('quantity');
                $unitCost = (string) $item->getRawOriginal('unit_cost');

                if (preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity) !== 1
                    || (float) $quantity <= 0
                    || preg_match('/^(?:0|[1-9]\d{0,13})(?:\.\d{1,4})?$/', $unitCost) !== 1) {
                    throw ValidationException::withMessages([
                        'items' => 'Quantity या unit cost का format मान्य नहीं है।',
                    ]);
                }

                if ($product->expiry_applicable && $item->expiry_date === null) {
                    throw ValidationException::withMessages([
                        'items' => 'इस product के प्रत्येक batch की expiry date आवश्यक है।',
                    ]);
                }

                $batchCode = $item->batch_code === null ? null : trim($item->batch_code);
                $identityKey = $batchCode === null || $batchCode === ''
                    ? 'AUTO-PUR-'.$purchase->id.'-'.$item->id
                    : $batchCode;

                $inventoryUnitCost = $this->taxCalculator->inventoryUnitCost($item, $itcEligible);
                $batch = ProductBatch::query()
                    ->where('product_id', $product->id)
                    ->where('identity_key', $identityKey)
                    ->where('unit_cost', $inventoryUnitCost)
                    ->lockForUpdate()
                    ->first();

                if ($batch === null) {
                    $batch = ProductBatch::query()->create([
                        'product_id' => $product->id,
                        'batch_code' => $batchCode === '' ? null : $batchCode,
                        'identity_key' => $identityKey,
                        'received_at' => $effectiveAt,
                        'manufacturing_date' => $item->manufacturing_date,
                        'expiry_date' => $item->expiry_date,
                        'unit_cost' => $inventoryUnitCost,
                        'remaining_qty' => '0.000',
                        'created_from_type' => 'purchase',
                        'created_from_id' => $purchase->id,
                        'created_from_line_id' => $item->id,
                        'created_by' => $actorId,
                    ]);
                } elseif (
                    $batch->manufacturing_date?->toDateString() !== $item->manufacturing_date?->toDateString()
                    || $batch->expiry_date?->toDateString() !== $item->expiry_date?->toDateString()

                ) {
                    throw ValidationException::withMessages([
                        'items' => 'एक ही product और batch code की cost layer में manufacturing date और expiry date समान होनी चाहिए।',
                    ]);
                }

                $item->forceFill(['batch_id' => $batch->id])->save();

                $idempotencyKey = hash('sha256', implode('|', [
                    'purchase.post',
                    $purchase->shop_id,
                    $purchase->id,
                    $item->id,
                ]));

                $this->movements->post(
                    (int) $product->id,
                    (int) $batch->id,
                    StockMovement::TYPE_PURCHASE_IN,
                    $quantity,
                    $effectiveAt,
                    'purchase',
                    (int) $purchase->id,
                    (int) $item->id,
                    $actorId,
                    $idempotencyKey,
                    ['document_number' => $purchase->document_number],
                );
            }

            $purchase->forceFill([
                'status' => Purchase::STATUS_POSTED,
                'itc_eligible_snapshot' => $itcEligible,
                'posted_at' => now(),
                'posted_by' => $actorId,
                'updated_by' => $actorId,
            ])->save();

            return $purchase->load('items');
        }, 3);
    }
}
