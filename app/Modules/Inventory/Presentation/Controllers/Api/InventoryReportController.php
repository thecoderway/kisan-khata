<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InventoryReportController extends Controller
{
    public function productStock(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'low_stock' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $today = CarbonImmutable::now($this->shopTimezone())->toDateString();
        $query = Product::query()->with('unit:id,name,unit_code')
            ->withSum(['batches as available_quantity' => function ($batches) use ($today): void {
                $batches->where('remaining_qty', '>', 0)
                    ->where(fn ($expiry) => $expiry->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today));
            }], 'remaining_qty')
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($q) => $q->where('is_active', ($filters['status'] ?? 'all') === 'active'))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('name', 'like', $term)->orWhere('product_code', 'like', $term);
            }))
            ->when(($filters['low_stock'] ?? false), fn ($q) => $q->whereNotNull('minimum_stock_qty')
                ->whereRaw('COALESCE((SELECT SUM(pb.remaining_qty) FROM product_batches pb WHERE pb.shop_id = products.shop_id AND pb.product_id = products.id AND pb.remaining_qty > 0 AND (pb.expiry_date IS NULL OR pb.expiry_date >= ?)), 0) <= products.minimum_stock_qty', [$today]))
            ->orderBy('name')->orderBy('id');

        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $rows = $page->getCollection()->map(fn (Product $product): array => [
            'product_id' => (int) $product->id,
            'product_name' => $product->name,
            'product_code' => $product->product_code,
            'unit' => $product->unit ? ['id' => (int) $product->unit->id, 'name' => $product->unit->name, 'unit_code' => $product->unit->unit_code] : null,
            'available_quantity' => (string) ($product->available_quantity ?? '0.000'),
            'minimum_stock_qty' => $product->minimum_stock_qty,
            'stock_status' => $product->minimum_stock_qty === null ? 'not_configured' : (BigDecimal::of((string) ($product->available_quantity ?? '0'))->isLessThanOrEqualTo((string) $product->minimum_stock_qty) ? 'low' : 'adequate'),
            'is_active' => (bool) $product->is_active,
        ])->values();

        $lowStockCount = (clone $query)->whereNotNull('minimum_stock_qty')
            ->whereRaw('COALESCE((SELECT SUM(pb.remaining_qty) FROM product_batches pb WHERE pb.shop_id = products.shop_id AND pb.product_id = products.id AND pb.remaining_qty > 0 AND (pb.expiry_date IS NULL OR pb.expiry_date >= ?)), 0) <= products.minimum_stock_qty', [$today])
            ->count();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'summary' => ['product_count' => $page->total(), 'low_stock_product_count' => $lowStockCount],
            ],
        ]);
    }

    public function batches(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'availability' => ['nullable', Rule::in(['available', 'all'])],
            'expiry' => ['nullable', Rule::in(['active', 'expired', 'expiring', 'all'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $today = CarbonImmutable::now($this->shopTimezone())->toDateString();
        $defaultDays = (int) (InventorySetting::query()->value('default_expiry_alert_days') ?? 30);
        $query = ProductBatch::query()->with(['product:id,name,product_code,unit_id', 'product.unit:id,name,unit_code'])
            ->when(isset($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
            ->when(($filters['availability'] ?? 'available') === 'available', fn ($q) => $q->where('remaining_qty', '>', 0))
            ->when(isset($filters['q']), fn ($q) => $q->whereHas('product', fn ($p) => $p->where('name', 'like', '%'.trim($filters['q']).'%')->orWhere('product_code', 'like', '%'.trim($filters['q']).'%')))
            ->when(($filters['expiry'] ?? 'active') === 'active', fn ($q) => $q->where(fn ($e) => $e->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today)))
            ->when(($filters['expiry'] ?? 'active') === 'expired', fn ($q) => $q->whereDate('expiry_date', '<', $today))
            ->when(($filters['expiry'] ?? 'active') === 'expiring', function ($q) use ($today, $defaultDays): void {
                $q->whereNotNull('expiry_date')->whereDate('expiry_date', '>=', $today)
                    ->whereRaw('expiry_date <= DATE_ADD(?, INTERVAL COALESCE((SELECT p.expiry_alert_days FROM products p WHERE p.id = product_batches.product_id AND p.shop_id = product_batches.shop_id), ?) DAY)', [$today, $defaultDays]);
            })
            ->orderBy('product_id')->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')->orderBy('received_at')->orderBy('id');

        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $data = $page->getCollection()->map(fn (ProductBatch $batch): array => [
            'id' => (int) $batch->id,
            'product' => ['id' => (int) $batch->product->id, 'name' => $batch->product->name, 'product_code' => $batch->product->product_code,
                'unit' => $batch->product->unit ? ['id' => (int) $batch->product->unit->id, 'name' => $batch->product->unit->name, 'unit_code' => $batch->product->unit->unit_code] : null],
            'batch_code' => $batch->batch_code,
            'received_at' => $batch->received_at?->toIso8601String(),
            'manufacturing_date' => $batch->manufacturing_date?->toDateString(),
            'expiry_date' => $batch->expiry_date?->toDateString(),
            'remaining_qty' => (string) $batch->remaining_qty,
            'unit_cost' => (string) $batch->unit_cost,
            'expiry_status' => $batch->expiry_date === null ? 'not_applicable' : ($batch->expiry_date->toDateString() < $today ? 'expired' : ($batch->expiry_date->toDateString() <= CarbonImmutable::parse($today)->addDays((int) ($batch->product->expiry_alert_days ?? $defaultDays))->toDateString() ? 'expiring_soon' : 'active')),
        ])->values();

        $filteredIds = (clone $query)->select('product_batches.id');
        $byUnit = DB::table('product_batches')
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'product_batches.product_id')
                    ->on('products.shop_id', '=', 'product_batches.shop_id');
            })
            ->whereIn('product_batches.id', $filteredIds)
            ->selectRaw('products.unit_id, COUNT(*) as batch_count, COALESCE(SUM(product_batches.remaining_qty), 0) as quantity')
            ->groupBy('products.unit_id')
            ->orderBy('products.unit_id')
            ->get()
            ->map(fn ($row): array => [
                'unit_id' => $row->unit_id === null ? null : (int) $row->unit_id,
                'batch_count' => (int) $row->batch_count,
                'quantity' => (string) $row->quantity,
            ]);

        return response()->json(['data' => $data, 'meta' => [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
            'summary' => ['batch_count' => $page->total(), 'positive_batch_count' => (clone $query)->where('remaining_qty', '>', 0)->count(), 'quantity_by_unit' => $byUnit],
        ]]);
    }

    public function movements(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'movement_type' => ['nullable', Rule::in([
                StockMovement::TYPE_OPENING_STOCK_IN, StockMovement::TYPE_PURCHASE_IN, StockMovement::TYPE_SALE_OUT,
                StockMovement::TYPE_CUSTOMER_RETURN_IN, StockMovement::TYPE_SUPPLIER_RETURN_OUT,
                StockMovement::TYPE_ADJUSTMENT_IN, StockMovement::TYPE_ADJUSTMENT_OUT,
                StockMovement::TYPE_DAMAGE_OUT, StockMovement::TYPE_EXPIRY_OUT,
            ])],
            'direction' => ['nullable', Rule::in(['in', 'out'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = StockMovement::query()->with(['product:id,name,product_code,unit_id', 'product.unit:id,name,unit_code', 'batch:id,product_id,batch_code,expiry_date', 'actor:id,name'])
            ->when(isset($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
            ->when(isset($filters['batch_id']), fn ($q) => $q->where('batch_id', $filters['batch_id']))
            ->when(isset($filters['movement_type']), fn ($q) => $q->where('movement_type', $filters['movement_type']))
            ->when(isset($filters['direction']), fn ($q) => $q->where('direction', $filters['direction']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('effective_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('effective_at', '<=', $filters['to']))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->whereHas('product', fn ($p) => $p->where('name', 'like', $term)->orWhere('product_code', 'like', $term))
                    ->orWhereHas('batch', fn ($b) => $b->where('batch_code', 'like', $term))
                    ->orWhere('source_id', 'like', $term)->orWhere('source_type', 'like', $term);
            }))
            ->orderByDesc('effective_at')->orderByDesc('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $data = $page->getCollection()->map(fn (StockMovement $movement): array => [
            'id' => (int) $movement->id, 'effective_at' => $movement->effective_at?->toIso8601String(),
            'product' => ['id' => (int) $movement->product->id, 'name' => $movement->product->name, 'product_code' => $movement->product->product_code,
                'unit' => $movement->product->unit ? ['id' => (int) $movement->product->unit->id, 'name' => $movement->product->unit->name, 'unit_code' => $movement->product->unit->unit_code] : null],
            'batch' => ['id' => (int) $movement->batch->id, 'batch_code' => $movement->batch->batch_code, 'expiry_date' => $movement->batch->expiry_date?->toDateString()],
            'movement_type' => $movement->movement_type, 'direction' => $movement->direction, 'quantity' => (string) $movement->quantity,
            'source_type' => $movement->source_type, 'source_id' => $movement->source_id,
            'actor' => $movement->actor ? ['id' => (int) $movement->actor->id, 'name' => $movement->actor->name] : null,
        ])->values();

        $filteredMovementIds = (clone $query)->select('stock_movements.id');
        $totals = DB::table('stock_movements')
            ->join('products as report_products', function ($join): void {
                $join->on('report_products.id', '=', 'stock_movements.product_id')
                    ->on('report_products.shop_id', '=', 'stock_movements.shop_id');
            })
            ->whereIn('stock_movements.id', $filteredMovementIds)
            ->selectRaw("report_products.unit_id, SUM(CASE WHEN stock_movements.direction = 'in' THEN stock_movements.quantity ELSE 0 END) as in_quantity, SUM(CASE WHEN stock_movements.direction = 'out' THEN stock_movements.quantity ELSE 0 END) as out_quantity, COUNT(*) as movement_count")
            ->groupBy('report_products.unit_id')
            ->orderBy('report_products.unit_id')
            ->get()
            ->map(fn ($row): array => [
                'unit_id' => (int) $row->unit_id,
                'in_quantity' => (string) $row->in_quantity,
                'out_quantity' => (string) $row->out_quantity,
                'movement_count' => (int) $row->movement_count,
            ]);

        return response()->json(['data' => $data, 'meta' => [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
            'summary' => ['movement_count' => $page->total(), 'quantity_by_unit' => $totals],
        ]]);
    }

    private function shopTimezone(): string
    {
        $shop = app(CurrentShop::class)->require();

        return $shop->timezone ?: config('app.timezone', 'UTC');
    }
}
