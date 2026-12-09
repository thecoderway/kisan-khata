<?php

namespace App\Modules\Inventory\Application;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleRevision;
use App\Tenancy\CurrentShop;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\BatchAvailabilityService;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class SaleInventoryRevisionService
{
    public function __construct(
        private readonly BatchAvailabilityService $availability,
        private readonly StockMovementPostingService $movements,
    ) {}

    /**
     * Lock the complete inventory scope and calculate an immutable revision plan.
     *
     * @param  array<int, array{product_id: int|string, quantity: string|int|float, lineage_key?: string|null}>  $items
     * @return array<string, mixed>
     */
    public function prepare(Sale $sale, array $items): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Sale item revision planning requires an active database transaction.');
        }

        if (count($items) > 100) {
            throw ValidationException::withMessages(['items' => 'एक बिक्री में अधिकतम 100 उत्पाद रखे जा सकते हैं।']);
        }

        $allItems = SaleItem::query()
            ->where('sale_id', $sale->getKey())
            ->orderBy('revision_number')
            ->orderBy('id')
            ->get();
        $latestItemRevision = (int) ($allItems->max('revision_number') ?? 0);
        $currentItems = $allItems->where('revision_number', $latestItemRevision)->values();
        $currentByLineage = $currentItems->keyBy('lineage_key');

        $normalized = [];
        $seenLineages = [];
        $seenProducts = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['product_id'], $item['quantity'])) {
                throw ValidationException::withMessages(['items' => 'हर उत्पाद के लिए उत्पाद और मात्रा देना आवश्यक है।']);
            }

            $productId = filter_var($item['product_id'], FILTER_VALIDATE_INT);
            $quantity = trim((string) $item['quantity']);
            $lineageKey = isset($item['lineage_key']) && $item['lineage_key'] !== ''
                ? trim((string) $item['lineage_key'])
                : null;

            if ($productId === false || $productId < 1) {
                throw ValidationException::withMessages(['items' => 'उत्पाद का चयन सही नहीं है।']);
            }

            if (
                preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/D', $quantity) !== 1
                || BigDecimal::of($quantity)->isLessThanOrEqualTo(BigDecimal::zero())
            ) {
                throw ValidationException::withMessages(['items' => 'मात्रा शून्य से अधिक और अधिकतम 3 दशमलव तक होनी चाहिए।']);
            }

            if (isset($seenProducts[$productId])) {
                throw ValidationException::withMessages(['items' => 'एक उत्पाद को एक ही बिक्री में दोबारा न जोड़ें; मात्रा जोड़कर दर्ज करें।']);
            }

            if ($lineageKey !== null) {
                if (! $currentByLineage->has($lineageKey) || isset($seenLineages[$lineageKey])) {
                    throw ValidationException::withMessages(['items' => 'बिक्री की उत्पाद पंक्ति का संशोधन संदर्भ अमान्य है।']);
                }

                $current = $currentByLineage->get($lineageKey);
                if ((int) $current->product_id !== $productId) {
                    throw ValidationException::withMessages(['items' => 'मौजूदा उत्पाद को बदलने के लिए पुरानी पंक्ति हटाएँ और नया उत्पाद जोड़ें।']);
                }

                $seenLineages[$lineageKey] = true;
            } else {
                $lineageKey = (string) Str::ulid();
            }

            $seenProducts[$productId] = true;
            $normalized[] = [
                'product_id' => $productId,
                'quantity' => (string) BigDecimal::of($quantity)->toScale(3),
                'lineage_key' => $lineageKey,
                'current' => $currentByLineage->get($lineageKey),
            ];
        }

        $productIds = collect($currentItems)->pluck('product_id')
            ->merge(collect($normalized)->pluck('product_id'))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $products = Product::query()
            ->with('unit')
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Product $product): int => (int) $product->getKey());

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages(['items' => 'इस दुकान के कुछ उत्पाद अब उपलब्ध नहीं हैं।']);
        }

        $today = now(app(CurrentShop::class)->require()->timezone ?: config('app.timezone', 'UTC'))->toDateString();
        $batches = ProductBatch::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->groupBy('product_id');

        $newItems = [];
        $outAllocations = [];
        $productTotal = BigDecimal::zero();

        foreach ($normalized as $line) {
            /** @var Product $product */
            $product = $products->get($line['product_id']);
            /** @var SaleItem|null $current */
            $current = $line['current'];
            $quantity = BigDecimal::of($line['quantity']);

            if ($current === null) {
                if (! $product->is_active || $product->unit === null || ! $product->unit->is_active) {
                    throw ValidationException::withMessages(['items' => 'नया उत्पाद सक्रिय होना चाहिए और उसकी इकाई भी सक्रिय होनी चाहिए।']);
                }

                $unitPrice = BigDecimal::of((string) $product->selling_price)->toScale(2);
                $productName = $product->name;
                $unitName = $product->unit->name;
                $anchorId = null;
                $outQuantity = $quantity;
            } else {
                $unitPrice = BigDecimal::of((string) $current->unit_price)->toScale(2);
                $productName = $current->product_name;
                $unitName = $current->unit_name;
                $anchorId = (int) SaleItem::query()
                    ->where('sale_id', $sale->getKey())
                    ->where('lineage_key', $line['lineage_key'])
                    ->orderBy('revision_number')
                    ->orderBy('id')
                    ->value('id');

                $oldQuantity = BigDecimal::of((string) $current->quantity);
                $difference = $quantity->minus($oldQuantity);
                $outQuantity = $difference->isGreaterThan(BigDecimal::zero()) ? $difference : BigDecimal::zero();

                if ($outQuantity->isGreaterThan(BigDecimal::zero()) && (! $product->is_active || $product->unit === null || ! $product->unit->is_active)) {
                    throw ValidationException::withMessages(['items' => 'निष्क्रिय उत्पाद या इकाई का स्टॉक बढ़ाकर बिक्री संशोधित नहीं की जा सकती।']);
                }
            }

            $lineTotal = $unitPrice->multipliedBy($quantity)->toScale(2, RoundingMode::HalfUp);
            $productTotal = $productTotal->plus($lineTotal);

            $newItems[] = [
                'product_id' => $line['product_id'],
                'product_name' => $productName,
                'unit_name' => $unitName,
                'quantity' => (string) $quantity->toScale(3),
                'unit_price' => (string) $unitPrice,
                'line_total' => (string) $lineTotal,
                'lineage_key' => $line['lineage_key'],
                'anchor_id' => $anchorId,
                'current' => $current,
            ];

            if ($outQuantity->isGreaterThan(BigDecimal::zero())) {
                foreach ($this->availability->allocate($product, (string) $outQuantity->toScale(3)) as $allocation) {
                    $outAllocations[] = [
                        'product_id' => $line['product_id'],
                        'batch_id' => (int) $allocation['batch']->getKey(),
                        'quantity' => $allocation['quantity'],
                        'lineage_key' => $line['lineage_key'],
                    ];
                }
            }
        }

        $productTotal = $productTotal->toScale(2);
        if (($currentItems->isNotEmpty() || $newItems !== []) && BigDecimal::of((string) $sale->amount)->isGreaterThan($productTotal)) {
            throw ValidationException::withMessages([
                'items' => 'संशोधित उत्पादों का कुल मूल्य बिक्री की मूल राशि से कम नहीं हो सकता। बिक्री की वित्तीय राशि नहीं बदली जाएगी।',
            ]);
        }

        $returns = [];
        foreach ($currentItems as $current) {
            $lineageKey = (string) $current->lineage_key;
            $desired = collect($newItems)->firstWhere('lineage_key', $lineageKey);
            $desiredQuantity = $desired === null ? BigDecimal::zero() : BigDecimal::of($desired['quantity']);
            $difference = BigDecimal::of((string) $current->quantity)->minus($desiredQuantity);

            if ($difference->isGreaterThan(BigDecimal::zero())) {
                $anchorId = (int) SaleItem::query()
                    ->where('sale_id', $sale->getKey())
                    ->where('lineage_key', $lineageKey)
                    ->orderBy('revision_number')
                    ->orderBy('id')
                    ->value('id');

                foreach ($this->outstandingBatchAllocations($sale, $anchorId, (int) $current->product_id) as $allocation) {
                    if ($difference->isZero()) {
                        break;
                    }

                    $availableToReturn = BigDecimal::of($allocation['quantity']);
                    $returnQuantity = $availableToReturn->isLessThan($difference) ? $availableToReturn : $difference;
                    $returns[] = [
                        'product_id' => (int) $current->product_id,
                        'batch_id' => (int) $allocation['batch_id'],
                        'quantity' => (string) $returnQuantity->toScale(3),
                        'anchor_id' => $anchorId,
                        'original_item_id' => (int) $current->getKey(),
                    ];
                    $difference = $difference->minus($returnQuantity);
                }

                if (! $difference->isZero()) {
                    throw new LogicException('Sale item stock-out history does not reconcile with its current quantity.');
                }
            }
        }

        usort($returns, fn (array $a, array $b): int => [$a['product_id'], $a['batch_id']] <=> [$b['product_id'], $b['batch_id']]);
        usort($outAllocations, fn (array $a, array $b): int => [$a['product_id'], $a['batch_id']] <=> [$b['product_id'], $b['batch_id']]);

        $oldSnapshots = $currentItems->map(fn (SaleItem $item): array => $this->snapshot($item))->keyBy('lineage_key')->sortKeys()->all();
        $newSnapshots = collect($newItems)->keyBy('lineage_key')->map(fn (array $item): array => [
            'lineage_key' => $item['lineage_key'],
            'product_id' => $item['product_id'],
            'product_name' => $item['product_name'],
            'unit_name' => $item['unit_name'],
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
            'line_total' => $item['line_total'],
        ])->sortKeys()->all();

        return [
            'has_changes' => $oldSnapshots !== $newSnapshots,
            'old_items' => array_values($oldSnapshots),
            'new_item_snapshots' => array_values($newSnapshots),
            'new_items' => $newItems,
            'returns' => $returns,
            'out_allocations' => $outAllocations,
            'product_total' => (string) $productTotal,
        ];
    }

    /**
     * Apply the prepared stock corrections and append the next item snapshots.
     *
     * @param  array<string, mixed>  $plan
     */
    public function apply(Sale $sale, SaleRevision $revision, array $plan, int $actorId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Sale item revision posting requires an active database transaction.');
        }

        $snapshotIds = [];
        foreach ($plan['new_items'] as $line) {
            $snapshot = SaleItem::query()->create([
                'sale_id' => $sale->getKey(),
                'revision_number' => $revision->revision_number,
                'lineage_key' => $line['lineage_key'],
                'product_id' => $line['product_id'],
                'product_name' => $line['product_name'],
                'unit_name' => $line['unit_name'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'line_total' => $line['line_total'],
                'created_at' => now(),
            ]);

            $snapshotIds[$line['lineage_key']] = [
                'id' => (int) $snapshot->getKey(),
                'anchor_id' => $line['anchor_id'] ?? (int) $snapshot->getKey(),
            ];
        }

        foreach ($plan['returns'] as $return) {
            $key = hash('sha256', 'sale-revision-return|'.$revision->getKey().'|'.$return['anchor_id'].'|'.$return['batch_id']);
            $this->movements->post(
                $return['product_id'],
                $return['batch_id'],
                StockMovement::TYPE_CUSTOMER_RETURN_IN,
                $return['quantity'],
                now(),
                'sale_revision',
                (int) $revision->getKey(),
                $return['anchor_id'],
                $actorId,
                $key,
                [
                    'sale_id' => $sale->getKey(),
                    'revision_number' => $revision->revision_number,
                    'original_sale_item_id' => $return['original_item_id'],
                    'reason' => $revision->correction_reason,
                ],
            );
        }

        foreach ($plan['out_allocations'] as $allocation) {
            $snapshot = $snapshotIds[$allocation['lineage_key']];
            $key = hash('sha256', 'sale-revision-sale-out|'.$revision->getKey().'|'.$snapshot['anchor_id'].'|'.$allocation['batch_id']);
            $this->movements->post(
                $allocation['product_id'],
                $allocation['batch_id'],
                StockMovement::TYPE_SALE_OUT,
                $allocation['quantity'],
                now(),
                'sale_revision_item',
                (int) $revision->getKey(),
                $snapshot['anchor_id'],
                $actorId,
                $key,
                [
                    'sale_id' => $sale->getKey(),
                    'revision_number' => $revision->revision_number,
                    'sale_item_snapshot_id' => $snapshot['id'],
                    'reason' => $revision->correction_reason,
                ],
            );
        }

        DB::table('sales')
            ->where('shop_id', $sale->shop_id)
            ->where('id', $sale->getKey())
            ->update(['product_total' => $plan['product_total']]);
    }

    /**
     * @return array<int, array{batch_id: int, quantity: string}>
     */
    private function outstandingBatchAllocations(Sale $sale, int $anchorId, int $productId): array
    {
        $rows = DB::table('stock_movements')
            ->where('shop_id', $sale->shop_id)
            ->where('product_id', $productId)
            ->where('source_line_id', $anchorId)
            ->where(function ($query): void {
                $query->where(function ($saleOut): void {
                    $saleOut->where('movement_type', StockMovement::TYPE_SALE_OUT)
                        ->whereIn('source_type', ['sale_item', 'sale_revision_item']);
                })->orWhere(function ($returned): void {
                    $returned->where('movement_type', StockMovement::TYPE_CUSTOMER_RETURN_IN)
                        ->where('source_type', 'sale_revision');
                });
            })
            ->select('batch_id')
            ->selectRaw("SUM(CASE WHEN direction = 'out' THEN quantity WHEN direction = 'in' THEN -quantity ELSE 0 END) AS outstanding_quantity")
            ->selectRaw('MAX(CASE WHEN direction = \'out\' THEN id ELSE 0 END) AS last_out_id')
            ->groupBy('batch_id')
            ->havingRaw("SUM(CASE WHEN direction = 'out' THEN quantity WHEN direction = 'in' THEN -quantity ELSE 0 END) > 0")
            ->orderByDesc('last_out_id')
            ->get();

        return $rows->map(fn ($row): array => [
            'batch_id' => (int) $row->batch_id,
            'quantity' => (string) BigDecimal::of((string) $row->outstanding_quantity)->toScale(3),
        ])->all();
    }

    private function snapshot(SaleItem $item): array
    {
        return [
            'lineage_key' => $item->lineage_key,
            'product_id' => (int) $item->product_id,
            'product_name' => $item->product_name,
            'unit_name' => $item->unit_name,
            'quantity' => $item->quantity,
            'unit_price' => $item->unit_price,
            'line_total' => $item->line_total,
        ];
    }
}
