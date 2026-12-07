<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Models\Shop;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use LogicException;

class BatchAvailabilityService
{
    /**
     * Return positive, non-expired batches in deterministic FEFO order.
     *
     * Batches without an expiry date are deliberately sorted after dated batches.
     *
     * @return Collection<int, ProductBatch>
     */
    public function eligibleBatches(Product|int $product): Collection
    {
        $product = $this->resolveProduct($product);
        $today = $this->shopToday();

        return ProductBatch::query()
            ->where('product_id', $product->id)
            ->where('remaining_qty', '>', 0)
            ->where(function ($query) use ($today): void {
                $query->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', $today);
            })
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Plan a FEFO allocation without mutating batches or the stock ledger.
     *
     * @return array<int, array{batch: ProductBatch, quantity: string}>
     */
    public function allocate(Product|int $product, string $requestedQuantity): array
    {
        $product = $this->resolveProduct($product);
        $requestedUnits = $this->toMilliUnits($requestedQuantity);

        if ($requestedUnits->isLessThanOrEqualTo(BigInteger::zero())) {
            throw new InvalidArgumentException('Requested stock quantity must be greater than zero.');
        }

        $remainingUnits = $requestedUnits;
        $allocations = [];

        foreach ($this->eligibleBatches($product) as $batch) {
            $batchUnits = $this->toMilliUnits((string) $batch->remaining_qty);
            $allocatedUnits = $batchUnits->isLessThan($remainingUnits) ? $batchUnits : $remainingUnits;

            if ($allocatedUnits->isLessThanOrEqualTo(BigInteger::zero())) {
                continue;
            }

            $allocations[] = [
                'batch' => $batch,
                'quantity' => $this->fromMilliUnits($allocatedUnits),
            ];

            $remainingUnits = $remainingUnits->minus($allocatedUnits);

            if ($remainingUnits->isZero()) {
                return $allocations;
            }
        }

        $availableUnits = $requestedUnits->minus($remainingUnits);

        throw new InsufficientStockException(
            (int) $product->id,
            $this->fromMilliUnits($requestedUnits),
            $this->fromMilliUnits($availableUnits),
        );
    }

    private function resolveProduct(Product|int $product): Product
    {
        if ($product instanceof Product) {
            if (! $product->exists || (int) $product->shop_id !== (int) app(CurrentShop::class)->id()) {
                throw new LogicException('The product does not belong to the current shop.');
            }

            return $product;
        }

        return Product::query()->findOrFail($product);
    }

    private function shopToday(): string
    {
        $shop = app(CurrentShop::class)->require();
        $timezone = $shop->timezone ?: config('app.timezone', 'UTC');

        return CarbonImmutable::now($timezone)->toDateString();
    }

    private function toMilliUnits(string $quantity): BigInteger
    {
        if (! preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity)) {
            throw new InvalidArgumentException('Stock quantities must be non-negative and have at most three decimal places.');
        }

        return BigInteger::of(BigDecimal::of($quantity)->multipliedBy(1000)->toScale(0)->toString());
    }

    private function fromMilliUnits(BigInteger $quantity): string
    {
        return BigDecimal::of($quantity->toString())->dividedBy(1000, 3)->toScale(3)->toString();
    }
}
