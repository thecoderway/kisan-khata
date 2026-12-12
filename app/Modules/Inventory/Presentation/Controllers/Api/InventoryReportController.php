<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerReturn;
use App\Models\Sale;
use App\Modules\Inventory\Domain\Models\InventoryAdjustmentDocument;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\InventorySupplierReturnDocument;
use App\Modules\Inventory\Domain\Models\InventoryWriteOffDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\Purchase;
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

    public function lowStock(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $today = CarbonImmutable::now($this->shopTimezone())->toDateString();
        $availableSql = '(SELECT COALESCE(SUM(pb.remaining_qty), 0) FROM product_batches pb WHERE pb.shop_id = products.shop_id AND pb.product_id = products.id AND pb.remaining_qty > 0 AND (pb.expiry_date IS NULL OR pb.expiry_date >= ?))';
        $query = Product::query()->with('unit:id,name,unit_code')
            ->whereNotNull('minimum_stock_qty')
            ->select('products.*')
            ->selectRaw($availableSql.' as available_quantity', [$today])
            ->whereRaw($availableSql.' <= products.minimum_stock_qty', [$today])
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($q) => $q->where('is_active', ($filters['status'] ?? 'all') === 'active'))
            ->when(isset($filters['q']), fn ($q) => $q->where(fn ($search) => $search->where('name', 'like', '%'.trim($filters['q']).'%')->orWhere('product_code', 'like', '%'.trim($filters['q']).'%')))
            ->orderBy('name')->orderBy('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $counts = $query->toBase()->reorder()->select([])->selectRaw('unit_id, COUNT(*) as product_count')->groupBy('unit_id')->orderBy('unit_id')->get()
            ->map(fn ($row): array => ['unit_id' => $row->unit_id === null ? null : (int) $row->unit_id, 'product_count' => (int) $row->product_count]);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product): array => [
                'product_id' => (int) $product->id, 'product_name' => $product->name, 'product_code' => $product->product_code,
                'unit' => $product->unit ? ['id' => (int) $product->unit->id, 'name' => $product->unit->name, 'unit_code' => $product->unit->unit_code] : null,
                'available_quantity' => (string) $product->available_quantity, 'minimum_stock_qty' => (string) $product->minimum_stock_qty,
                'shortage_quantity' => (string) BigDecimal::of((string) $product->minimum_stock_qty)->minus((string) $product->available_quantity)->max(BigDecimal::zero())->toScale(3),
                'is_active' => (bool) $product->is_active,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['low_stock_product_count' => $page->total(), 'product_count_by_unit' => $counts]],
        ]);
    }

    public function expiry(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'product_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['expired', 'expiring_soon', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $today = CarbonImmutable::now($this->shopTimezone());
        $todayString = $today->toDateString();
        $defaultDays = (int) (InventorySetting::query()->value('default_expiry_alert_days') ?? 30);
        $query = ProductBatch::query()->with(['product:id,name,product_code,unit_id,expiry_alert_days', 'product.unit:id,name,unit_code'])
            ->where('remaining_qty', '>', 0)->whereNotNull('expiry_date')
            ->whereRaw('expiry_date <= DATE_ADD(?, INTERVAL COALESCE((SELECT p.expiry_alert_days FROM products p WHERE p.id = product_batches.product_id AND p.shop_id = product_batches.shop_id), ?) DAY)', [$todayString, $defaultDays])
            ->when(isset($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('expiry_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('expiry_date', '<=', $filters['to']))
            ->when(isset($filters['status']) && $filters['status'] !== 'all', fn ($q) => $filters['status'] === 'expired' ? $q->whereDate('expiry_date', '<', $todayString) : $q->whereDate('expiry_date', '>=', $todayString))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('batch_code', 'like', $term)->orWhereHas('product', fn ($product) => $product->where('name', 'like', $term)->orWhere('product_code', 'like', $term));
            }))
            ->orderBy('expiry_date')->orderBy('product_id')->orderBy('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $summary = DB::table('product_batches')
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'product_batches.product_id')->on('products.shop_id', '=', 'product_batches.shop_id');
            })
            ->whereIn('product_batches.id', (clone $query)->select('product_batches.id'))
            ->selectRaw("products.unit_id, CASE WHEN product_batches.expiry_date < ? THEN 'expired' ELSE 'expiring_soon' END as expiry_status, COUNT(*) as batch_count, SUM(product_batches.remaining_qty) as quantity", [$todayString])
            ->groupBy('products.unit_id', 'expiry_status')->orderBy('products.unit_id')->get()
            ->map(fn ($row): array => ['unit_id' => (int) $row->unit_id, 'status' => $row->expiry_status, 'batch_count' => (int) $row->batch_count, 'quantity' => (string) $row->quantity]);

        return response()->json([
            'data' => $page->getCollection()->map(function (ProductBatch $batch) use ($today, $defaultDays): array {
                $effectiveDays = (int) ($batch->product->expiry_alert_days ?? $defaultDays);
                $expiryDate = CarbonImmutable::parse($batch->expiry_date->toDateString(), $today->getTimezone())->startOfDay();

                return [
                    'id' => (int) $batch->id, 'product' => ['id' => (int) $batch->product->id, 'name' => $batch->product->name, 'product_code' => $batch->product->product_code,
                        'unit' => $batch->product->unit ? ['id' => (int) $batch->product->unit->id, 'name' => $batch->product->unit->name, 'unit_code' => $batch->product->unit->unit_code] : null],
                    'batch_code' => $batch->batch_code, 'expiry_date' => $expiryDate->toDateString(), 'remaining_qty' => (string) $batch->remaining_qty,
                    'status' => $expiryDate->lt($today->startOfDay()) ? 'expired' : 'expiring_soon',
                    'days_until_expiry' => (int) $today->startOfDay()->diffInDays($expiryDate, false), 'effective_alert_days' => $effectiveDays,
                ];
            })->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['batch_count' => $page->total(), 'quantity_by_unit_and_status' => $summary]],
        ]);
    }

    public function purchases(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = Purchase::query()->with(['supplier:id,name', 'creator:id,name', 'poster:id,name'])
            ->withCount('items')
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['supplier_id']), fn ($q) => $q->where('supplier_id', $filters['supplier_id']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('purchase_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('purchase_date', '<=', $filters['to']))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('document_number', 'like', $term)->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', $term));
            }))
            ->orderByDesc('purchase_date')->orderByDesc('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $summary = $query->toBase()->reorder()->select([])->selectRaw("COUNT(*) as document_count, SUM(status = 'posted') as posted_count, SUM(status = 'draft') as draft_count, COALESCE(SUM(invoice_total), 0) as invoice_total")->first();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Purchase $purchase): array => [
                'id' => (int) $purchase->id, 'document_number' => $purchase->document_number,
                'purchase_date' => $purchase->purchase_date?->toDateString(), 'supplier' => $purchase->supplier ? ['id' => (int) $purchase->supplier->id, 'name' => $purchase->supplier->name] : null,
                'status' => $purchase->status, 'items_count' => (int) $purchase->items_count,
                'invoice_total' => (string) $purchase->invoice_total, 'itc_eligible' => (bool) $purchase->itc_eligible_snapshot,
                'creator' => $purchase->creator ? ['id' => (int) $purchase->creator->id, 'name' => $purchase->creator->name] : null,
                'posted_at' => $purchase->posted_at?->toIso8601String(),
                'poster' => $purchase->poster ? ['id' => (int) $purchase->poster->id, 'name' => $purchase->poster->name] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['document_count' => (int) $summary->document_count, 'posted_count' => (int) $summary->posted_count, 'draft_count' => (int) $summary->draft_count, 'invoice_total' => (string) $summary->invoice_total]],
        ]);
    }

    public function supplierReturns(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'supplier_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = InventorySupplierReturnDocument::query()->with(['supplier:id,name', 'creator:id,name', 'poster:id,name'])
            ->withCount('items')
            ->when(($filters['status'] ?? 'posted') !== 'all', fn ($q) => $q->where('status', $filters['status'] ?? 'posted'))
            ->when(isset($filters['supplier_id']), fn ($q) => $q->where('supplier_id', $filters['supplier_id']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('return_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('return_date', '<=', $filters['to']))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('document_number', 'like', $term)->orWhere('supplier_name_snapshot', 'like', $term);
            }))
            ->orderByDesc('return_date')->orderByDesc('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $summary = $query->toBase()->reorder()->select([])->selectRaw('COUNT(*) as document_count')->first();
        $quantityByUnit = DB::table('inventory_supplier_return_items as items')
            ->join('inventory_supplier_return_documents as docs', function ($join): void {
                $join->on('docs.id', '=', 'items.inventory_supplier_return_document_id')->on('docs.shop_id', '=', 'items.shop_id');
            })
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')->on('products.shop_id', '=', 'items.shop_id');
            })
            ->whereIn('docs.id', (clone $query)->select('id'))
            ->selectRaw('products.unit_id, SUM(items.quantity) as quantity')
            ->groupBy('products.unit_id')->orderBy('products.unit_id')->get()
            ->map(fn ($row): array => ['unit_id' => (int) $row->unit_id, 'quantity' => (string) $row->quantity]);

        return response()->json([
            'data' => $page->getCollection()->map(fn (InventorySupplierReturnDocument $document): array => [
                'id' => (int) $document->id, 'document_number' => $document->document_number, 'return_date' => $document->return_date?->toDateString(),
                'supplier' => ['id' => (int) $document->supplier_id, 'name' => $document->supplier_name_snapshot],
                'status' => $document->status, 'items_count' => (int) $document->items_count,
                'creator' => $document->creator ? ['id' => (int) $document->creator->id, 'name' => $document->creator->name] : null,
                'posted_at' => $document->posted_at?->toIso8601String(),
                'poster' => $document->poster ? ['id' => (int) $document->poster->id, 'name' => $document->poster->name] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['document_count' => (int) $summary->document_count, 'quantity_by_unit' => $quantityByUnit]],
        ]);
    }

    public function customerReturns(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'customer_id' => ['nullable', 'integer', 'min:1'], 'sale_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['posted', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = CustomerReturn::query()->with(['sale:id,sale_number,sale_date', 'customer:id,name_original', 'items'])
            ->withCount('items')
            ->when(($filters['status'] ?? 'posted') !== 'all', fn ($q) => $q->where('status', strtoupper($filters['status'] ?? 'posted')))
            ->when(isset($filters['customer_id']), fn ($q) => $q->where('customer_id', $filters['customer_id']))
            ->when(isset($filters['sale_id']), fn ($q) => $q->where('sale_id', $filters['sale_id']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('return_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('return_date', '<=', $filters['to']))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('return_number', 'like', $term)->orWhereHas('sale', fn ($sale) => $sale->where('sale_number', 'like', $term))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name_original', 'like', $term));
            }))
            ->orderByDesc('return_date')->orderByDesc('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $summary = $query->toBase()->reorder()->select([])->selectRaw('COUNT(*) as document_count, COALESCE(SUM(return_amount), 0) as return_amount, COALESCE(SUM(cash_refund_amount), 0) as cash_refund_amount, COALESCE(SUM(credit_adjustment_amount), 0) as credit_adjustment_amount')->first();

        return response()->json([
            'data' => $page->getCollection()->map(fn (CustomerReturn $return): array => [
                'id' => (int) $return->id, 'return_number' => $return->return_number, 'return_date' => $return->return_date?->toDateString(),
                'sale' => $return->sale ? ['id' => (int) $return->sale->id, 'number' => $return->sale->sale_number, 'date' => $return->sale->sale_date?->toDateString()] : null,
                'customer' => $return->customer ? ['id' => (int) $return->customer->id, 'name' => $return->customer->name_original] : null,
                'return_amount' => (string) $return->return_amount, 'cash_refund_amount' => (string) $return->cash_refund_amount,
                'credit_adjustment_amount' => (string) $return->credit_adjustment_amount, 'status' => $return->status,
                'items_count' => (int) $return->items_count,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['document_count' => (int) $summary->document_count, 'return_amount' => (string) $summary->return_amount,
                    'cash_refund_amount' => (string) $summary->cash_refund_amount, 'credit_adjustment_amount' => (string) $summary->credit_adjustment_amount]],
        ]);
    }

    public function adjustments(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = InventoryAdjustmentDocument::query()->with(['creator:id,name', 'poster:id,name'])
            ->withCount('items')
            ->when(($filters['status'] ?? 'posted') !== 'all', fn ($q) => $q->where('status', $filters['status'] ?? 'posted'))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('adjustment_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('adjustment_date', '<=', $filters['to']))
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('document_number', 'like', $term)->orWhere('reason', 'like', $term)
                    ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', $term)->orWhere('product_code', 'like', $term));
            }))
            ->orderByDesc('adjustment_date')->orderByDesc('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $summary = $query->toBase()->reorder()->select([])->selectRaw('COUNT(*) as document_count')->first();
        $quantities = DB::table('inventory_adjustment_items as items')
            ->join('inventory_adjustment_documents as docs', function ($join): void {
                $join->on('docs.id', '=', 'items.inventory_adjustment_document_id')->on('docs.shop_id', '=', 'items.shop_id');
            })
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')->on('products.shop_id', '=', 'items.shop_id');
            })
            ->whereIn('docs.id', (clone $query)->select('id'))
            ->selectRaw('products.unit_id, items.adjustment_type, SUM(items.quantity) as quantity')
            ->groupBy('products.unit_id', 'items.adjustment_type')->orderBy('products.unit_id')->get()
            ->map(fn ($row): array => ['unit_id' => (int) $row->unit_id, 'adjustment_type' => $row->adjustment_type, 'quantity' => (string) $row->quantity]);

        return response()->json([
            'data' => $page->getCollection()->map(fn (InventoryAdjustmentDocument $document): array => [
                'id' => (int) $document->id, 'document_number' => $document->document_number,
                'adjustment_date' => $document->adjustment_date?->toDateString(), 'status' => $document->status, 'reason' => $document->reason,
                'items_count' => (int) $document->items_count, 'creator' => $document->creator ? ['id' => (int) $document->creator->id, 'name' => $document->creator->name] : null,
                'posted_at' => $document->posted_at?->toIso8601String(), 'poster' => $document->poster ? ['id' => (int) $document->poster->id, 'name' => $document->poster->name] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['document_count' => (int) $summary->document_count, 'quantity_by_unit_and_type' => $quantities]],
        ]);
    }

    public function writeOffs(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'type' => ['nullable', Rule::in(['damage', 'expiry'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = InventoryWriteOffDocument::query()->with(['creator:id,name', 'poster:id,name'])
            ->withCount('items')
            ->when(($filters['status'] ?? 'posted') !== 'all', fn ($q) => $q->where('status', $filters['status'] ?? 'posted'))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('write_off_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('write_off_date', '<=', $filters['to']))
            ->when(isset($filters['type']), fn ($q) => $q->whereHas('items', fn ($item) => $item->where('write_off_type', $filters['type']))
            )
            ->when(isset($filters['q']), fn ($q) => $q->where(function ($search) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $search->where('document_number', 'like', $term)
                    ->orWhereHas('items', fn ($item) => $item->where('reason', 'like', $term)->orWhereHas('product', fn ($product) => $product->where('name', 'like', $term)->orWhere('product_code', 'like', $term)));
            }))
            ->orderByDesc('write_off_date')->orderByDesc('id');
        $page = (clone $query)->paginate((int) ($filters['per_page'] ?? 20));
        $summary = $query->toBase()->reorder()->select([])->selectRaw('COUNT(*) as document_count')->first();
        $quantities = DB::table('inventory_write_off_items as items')
            ->join('inventory_write_off_documents as docs', function ($join): void {
                $join->on('docs.id', '=', 'items.inventory_write_off_document_id')->on('docs.shop_id', '=', 'items.shop_id');
            })
            ->join('products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')->on('products.shop_id', '=', 'items.shop_id');
            })
            ->whereIn('docs.id', (clone $query)->select('id'))
            ->selectRaw('products.unit_id, items.write_off_type, SUM(items.quantity) as quantity')
            ->groupBy('products.unit_id', 'items.write_off_type')->orderBy('products.unit_id')->get()
            ->map(fn ($row): array => ['unit_id' => (int) $row->unit_id, 'write_off_type' => $row->write_off_type, 'quantity' => (string) $row->quantity]);

        return response()->json([
            'data' => $page->getCollection()->map(fn (InventoryWriteOffDocument $document): array => [
                'id' => (int) $document->id, 'document_number' => $document->document_number,
                'write_off_date' => $document->write_off_date?->toDateString(), 'status' => $document->status,
                'items_count' => (int) $document->items_count, 'creator' => $document->creator ? ['id' => (int) $document->creator->id, 'name' => $document->creator->name] : null,
                'posted_at' => $document->posted_at?->toIso8601String(), 'poster' => $document->poster ? ['id' => (int) $document->poster->id, 'name' => $document->poster->name] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'summary' => ['document_count' => (int) $summary->document_count, 'quantity_by_unit_and_type' => $quantities]],
        ]);
    }

    private function shopTimezone(): string
    {
        $shop = app(CurrentShop::class)->require();

        return $shop->timezone ?: config('app.timezone', 'UTC');
    }
}
