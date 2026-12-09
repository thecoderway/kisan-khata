<?php

namespace App\Modules\Inventory\Application;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\BatchAvailabilityService;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

class SaleInventoryPostingService
{
    public function __construct(
        private readonly BatchAvailabilityService $availability,
        private readonly StockMovementPostingService $movements,
    ) {
    }

    /**
     * Post immutable Sale item snapshots and FEFO stock movements.
     *
     * The caller must wrap this operation in the same outer financial transaction
     * that posts the Sale and any automatic sale-day Payment.
     *
     * @param array<int, array{product_id: int|string, quantity: string|int|float}> $items
     */
    public function post(Sale $sale, array $items, int $actorId): string
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Sale inventory posting must run inside the financial posting transaction.');
        }

        if ($items === [] || count($items) > 100) {
            throw new InvalidArgumentException('A product Sale must contain between 1 and 100 items.');
        }

        $normalized = [];
        $productIds = [];

        foreach ($items as $item) {
            if (is_array($item) === false || isset($item['product_id'], $item['quantity']) === false) {
                throw new InvalidArgumentException('Each Sale item requires a Product and quantity.');
            }

            $productId = filter_var($item['product_id'], FILTER_VALIDATE_INT);
            $quantity = trim((string) $item['quantity']);

            if ($productId === false || $productId < 1) {
                throw new InvalidArgumentException('Sale item Product IDs must be positive integers.');
            }

            if (preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/D', $quantity) !== 1
                || BigDecimal::of($quantity)->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw new InvalidArgumentException('Sale item quantities must be positive and have at most three decimal places.');
            }

            if (in_array($productId, $productIds, true)) {
                throw new InvalidArgumentException('A Product may appear only once in a Sale; combine its quantities.');
            }

            $productIds[] = $productId;
            $normalized[$productId] = BigDecimal::of($quantity)->toScale(3)->toFixed(3);
        }

        sort($productIds, SORT_NUMERIC);

        // Canonical lock order: all Products by ascending ID, then their Batches
        // in FEFO order. Stock movement posting follows this same order.
        $products = Product::query()
            ->with('unit')
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Product $product): int => (int) $product->getKey());

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages([
                'items' => 'चुने गए कुछ उत्पाद इस दुकान में उपलब्ध नहीं हैं।',
            ]);
        }

        $shopId = (int) app(CurrentShop::class)->require()->getKey();
        $today = CarbonImmutable::now(
            app(CurrentShop::class)->require()->timezone ?: config('app.timezone', 'UTC')
        )->toDateString();
        $lockedBatches = [];

        foreach ($productIds as $productId) {
            $product = $products->get($productId);

            if ($product->is_active === false || $product->unit === null || $product->unit->is_active === false) {
                throw ValidationException::withMessages([
                    'items' => 'निष्क्रिय उत्पाद या इकाई की बिक्री नहीं की जा सकती।',
                ]);
            }

            $lockedBatches[$productId] = ProductBatch::query()
                ->where('product_id', $productId)
                ->where('remaining_qty', '>', 0)
                ->where(function ($query) use ($today): void {
                    $query->whereNull('expiry_date')
                        ->orWhereDate('expiry_date', '>=', $today);
                })
                ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('expiry_date')
                ->orderBy('received_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        }

        $productTotal = BigDecimal::zero();
        $prepared = [];

        foreach ($productIds as $productId) {
            $product = $products->get($productId);
            $quantity = $normalized[$productId];
            $unitPrice = BigDecimal::of((string) $product->selling_price)->toScale(2);
            $lineTotal = $unitPrice
                ->multipliedBy(BigDecimal::of($quantity))
                ->toScale(2, RoundingMode::HalfUp);
            $productTotal = $productTotal->plus($lineTotal);

            $prepared[] = [
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice->toFixed(2),
                'line_total' => $lineTotal->toFixed(2),
                'allocations' => $this->availability->allocate($product, $quantity),
            ];
        }

        $productTotal = $productTotal->toScale(2);

        if (BigDecimal::of((string) $sale->amount)->isGreaterThan($productTotal)) {
            throw ValidationException::withMessages([
                'amount' => 'डिस्काउंट के बाद बिक्री राशि उत्पादों की कुल कीमत से अधिक नहीं हो सकती।',
            ]);
        }

        $effectiveAt = CarbonImmutable::parse($sale->sale_date->toDateString().' 00:00:00');
        $now = now();

        foreach ($prepared as $line) {
            /** @var Product $product */
            $product = $line['product'];
            $saleItem = SaleItem::query()->create([
                'sale_id' => $sale->getKey(),
                'revision_number' => 0,
                'lineage_key' => (string) Str::ulid(),
                'product_id' => $product->getKey(),
                'product_name' => $product->name,
                'unit_name' => $product->unit->name,
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'line_total' => $line['line_total'],
                'created_at' => $now,
            ]);

            foreach ($line['allocations'] as $allocation) {
                /** @var ProductBatch $batch */
                $batch = $allocation['batch'];
                $movementKey = hash(
                    'sha256',
                    'sale-stock-out|'.$sale->getKey().'|'.$saleItem->getKey().'|'.$batch->getKey()
                );

                $this->movements->post(
                    (int) $product->getKey(),
                    (int) $batch->getKey(),
                    StockMovement::TYPE_SALE_OUT,
                    $allocation['quantity'],
                    $effectiveAt,
                    'sale_item',
                    (int) $sale->getKey(),
                    (int) $saleItem->getKey(),
                    $actorId,
                    $movementKey,
                    [
                        'sale_number' => $sale->sale_number,
                        'sale_item_id' => $saleItem->getKey(),
                        'revision_number' => 0,
                    ],
                );
            }
        }

        return $productTotal->toFixed(2);
    }
}
