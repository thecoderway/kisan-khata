<?php

namespace App\Modules\Auth\Application;

use App\Models\Shop;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class DashboardBusinessOverview
{
    /**
     * Read-only operational snapshot for the current shop.
     *
     * @return array{
     *   debtor_count: int,
     *   top_debtors: Collection<int, object>,
     *   low_stock_count: int,
     *   out_of_stock_count: int,
     *   low_stock_products: Collection<int, object>,
     *   out_of_stock_products: Collection<int, object>,
     *   expiry_batch_count: int,
     *   expiry_batches: Collection<int, object>
     * }
     */
    public function forCurrentShop(): array
    {
        $shop = app(CurrentShop::class)->require();

        if (! $shop instanceof Shop) {
            throw new LogicException('A current shop context is required for the dashboard overview.');
        }

        $shopId = (int) $shop->getKey();
        $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
        $today = CarbonImmutable::now($timezone)->toDateString();
        $defaultExpiryDays = (int) (DB::table('inventory_settings')
            ->where('shop_id', $shopId)
            ->value('default_expiry_alert_days') ?? 30);

        $debtors = DB::table('customer_accounts')
            ->join('customers', function ($join): void {
                $join->on('customers.id', '=', 'customer_accounts.customer_id')
                    ->on('customers.shop_id', '=', 'customer_accounts.shop_id');
            })
            ->where('customer_accounts.shop_id', $shopId)
            ->whereNull('customers.deleted_at')
            ->where('customer_accounts.total_payable', '>', 0);

        $debtorCount = (clone $debtors)->count();

        $topDebtors = (clone $debtors)
            ->select([
                'customers.id',
                'customers.name_original',
                'customers.name_hi',
                'customers.name_en',
                'customers.mobile',
                'customer_accounts.principal_balance',
                'customer_accounts.interest_balance',
                'customer_accounts.total_payable',
            ])
            ->orderByDesc('customer_accounts.total_payable')
            ->orderBy('customers.name_original')
            ->limit(5)
            ->get();

        $availableStock = DB::table('product_batches')
            ->select('shop_id', 'product_id')
            ->selectRaw('SUM(remaining_qty) AS available_quantity')
            ->where('shop_id', $shopId)
            ->where('remaining_qty', '>', 0)
            ->where(function ($query) use ($today): void {
                $query->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today);
            })
            ->groupBy('shop_id', 'product_id');

        $products = DB::table('products')
            ->leftJoinSub($availableStock, 'available_stock', function ($join): void {
                $join->on('available_stock.shop_id', '=', 'products.shop_id')
                    ->on('available_stock.product_id', '=', 'products.id');
            })
            ->leftJoin('units', function ($join): void {
                $join->on('units.id', '=', 'products.unit_id')
                    ->on('units.shop_id', '=', 'products.shop_id');
            })
            ->where('products.shop_id', $shopId)
            ->where('products.is_active', true);

        $stockExpression = 'COALESCE(available_stock.available_quantity, 0)';

        $lowStockCount = (clone $products)
            ->whereNotNull('products.minimum_stock_qty')
            ->whereRaw($stockExpression.' > 0')
            ->whereRaw($stockExpression.' <= products.minimum_stock_qty')
            ->count('products.id');

        $outOfStockCount = (clone $products)
            ->whereRaw($stockExpression.' <= 0')
            ->count('products.id');

        $lowStockProducts = (clone $products)
            ->whereNotNull('products.minimum_stock_qty')
            ->whereRaw($stockExpression.' > 0')
            ->whereRaw($stockExpression.' <= products.minimum_stock_qty')
            ->select([
                'products.id',
                'products.name',
                'products.minimum_stock_qty',
                'units.name as unit_name',
            ])
            ->selectRaw($stockExpression.' AS available_quantity')
            ->orderByRaw($stockExpression.' ASC')
            ->orderBy('products.name')
            ->limit(50)
            ->get();

        $outOfStockProducts = (clone $products)
            ->whereRaw($stockExpression.' <= 0')
            ->select([
                'products.id',
                'products.name',
                'products.minimum_stock_qty',
                'units.name as unit_name',
            ])
            ->selectRaw($stockExpression.' AS available_quantity')
            ->orderBy('products.name')
            ->limit(50)
            ->get();

        $expiryQuery = DB::table('product_batches')
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'product_batches.product_id')
                    ->on('products.shop_id', '=', 'product_batches.shop_id');
            })
            ->leftJoin('units', function ($join): void {
                $join->on('units.id', '=', 'products.unit_id')
                    ->on('units.shop_id', '=', 'products.shop_id');
            })
            ->where('product_batches.shop_id', $shopId)
            ->where('products.is_active', true)
            ->where('products.expiry_applicable', true)
            ->whereNotNull('product_batches.expiry_date')
            ->where('product_batches.remaining_qty', '>', 0);

        if (DB::connection()->getDriverName() === 'sqlite') {
            $expiryQuery->whereRaw(
                "date(product_batches.expiry_date) <= date(?, '+' || COALESCE(products.expiry_alert_days, ?) || ' days')",
                [$today, $defaultExpiryDays],
            );
        } else {
            $expiryQuery->whereRaw(
                'product_batches.expiry_date <= DATE_ADD(?, INTERVAL COALESCE(products.expiry_alert_days, ?) DAY)',
                [$today, $defaultExpiryDays],
            );
        }

        $expiryBatchCount = (clone $expiryQuery)->count('product_batches.id');

        $expiryBatches = (clone $expiryQuery)
            ->select([
                'products.id as product_id',
                'products.name as product_name',
                'units.name as unit_name',
                'product_batches.batch_code',
                'product_batches.expiry_date',
                'product_batches.remaining_qty',
            ])
            ->selectRaw('CASE WHEN product_batches.expiry_date < ? THEN ? ELSE ? END AS expiry_status', [$today, 'expired', 'expiring_soon'])
            ->orderBy('product_batches.expiry_date')
            ->orderBy('products.name')
            ->limit(50)
            ->get();

        return [
            'debtor_count' => $debtorCount,
            'top_debtors' => $topDebtors,
            'low_stock_count' => $lowStockCount,
            'out_of_stock_count' => $outOfStockCount,
            'low_stock_products' => $lowStockProducts,
            'out_of_stock_products' => $outOfStockProducts,
            'expiry_batch_count' => $expiryBatchCount,
            'expiry_batches' => $expiryBatches,
        ];
    }
}
