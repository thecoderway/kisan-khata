<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Models\Shop;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use LogicException;

class InventoryAlertQueryService
{
    /**
     * @return \Illuminate\Support\Collection<int, array{product: \App\Modules\Inventory\Domain\Models\Product, available_quantity: string, minimum_stock_qty: int}>
     */
    public function lowStockAlerts(): Collection
    {
        $today = $this->shopToday();

        return Product::query()
            ->whereNotNull('minimum_stock_qty')
            ->with(['batches' => function ($query) use ($today): void {
                $query->where('remaining_qty', '>', 0)
                    ->where(function ($batchQuery) use ($today): void {
                        $batchQuery->whereNull('expiry_date')
                            ->orWhereDate('expiry_date', '>=', $today);
                    });
            }])
            ->get()
            ->map(function (Product $product): ?array {
                $available = BigDecimal::zero();

                foreach ($product->batches as $batch) {
                    $available = $available->plus((string) $batch->remaining_qty);
                }

                $available = $available->toScale(3);

                if ($available->isGreaterThan((string) $product->minimum_stock_qty)) {
                    return null;
                }

                return [
                    'product' => $product,
                    'available_quantity' => $available->toScale(3)->toString(),
                    'minimum_stock_qty' => (int) $product->minimum_stock_qty,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Return positive-stock batches that are expired or within their effective alert window.
     *
     * @return Collection<int, array{product: Product, batch: \App\Modules\Inventory\Domain\Models\ProductBatch, status: string, effective_alert_days: int, days_until_expiry: int}>
     */
    public function expiryAlerts(): Collection
    {
        $today = CarbonImmutable::now($this->shopTimezone())->startOfDay();
        $defaultDays = (int) (InventorySetting::query()->value('default_expiry_alert_days') ?? 30);

        return Product::query()
            ->with(['batches' => fn ($query) => $query
                ->whereNotNull('expiry_date')
                ->where('remaining_qty', '>', 0)])
            ->get()
            ->flatMap(function (Product $product) use ($today, $defaultDays): array {
                $effectiveDays = (int) ($product->expiry_alert_days ?? $defaultDays);

                return $product->batches
                    ->map(function ($batch) use ($product, $today, $effectiveDays): ?array {
                        $expiryDate = CarbonImmutable::parse($batch->expiry_date->toDateString(), $today->getTimezone())->startOfDay();
                        $daysUntilExpiry = (int) $today->diffInDays($expiryDate, false);

                        if ($expiryDate->lt($today)) {
                            $status = 'expired';
                        } elseif ($expiryDate->lte($today->addDays($effectiveDays))) {
                            $status = 'expiring_soon';
                        } else {
                            return null;
                        }

                        return [
                            'product' => $product,
                            'batch' => $batch,
                            'status' => $status,
                            'effective_alert_days' => $effectiveDays,
                            'days_until_expiry' => $daysUntilExpiry,
                        ];
                    })
                    ->filter()
                    ->all();
            })
            ->values();
    }

    private function shopToday(): string
    {
        return CarbonImmutable::now($this->shopTimezone())->toDateString();
    }

    private function shopTimezone(): string
    {
        $shop = app(CurrentShop::class)->require();

        if (!$shop instanceof \App\Models\Shop) {
            throw new LogicException('A current shop context is required for inventory alerts.');
        }

        return $shop->timezone ?: config('app.timezone', 'UTC');
    }
}
