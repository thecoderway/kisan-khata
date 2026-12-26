<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\InventoryAlertQueryService;
use App\Modules\Inventory\Domain\Services\StockLedgerReconciliationService;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InventoryStockController extends Controller
{
    public function productStockSummary(Request $request, InventoryAlertQueryService $alerts): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $filters = $request->validate([
            'availability' => ['nullable', Rule::in(['available', 'zero', 'all', 'all_products'])],
            'expiry' => ['nullable', Rule::in(['active', 'expired', 'expiring', 'all'])],
        ]);

        $availability = $filters['availability'] ?? 'available';
        $expiry = $filters['expiry'] ?? 'active';
        $today = CarbonImmutable::now($this->shopTimezone())->toDateString();
        $expiringBatchIds = $expiry === 'expiring'
            ? $alerts->expiryAlerts()
                ->filter(fn (array $alert): bool => $alert['status'] === 'expiring_soon')
                ->map(fn (array $alert): int => (int) $alert['batch']->id)
                ->all()
            : [];

        $matchingBatches = function ($query) use ($expiry, $today, $expiringBatchIds): void {
            if ($expiry === 'active') {
                $query->where(fn ($batchQuery) => $batchQuery->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', $today));
            } elseif ($expiry === 'expired') {
                $query->whereDate('expiry_date', '<', $today);
            } elseif ($expiry === 'expiring') {
                $query->whereIn('id', $expiringBatchIds);
            }
        };

        $positiveMatchingBatches = function ($query) use ($matchingBatches): void {
            $query->where('remaining_qty', '>', 0);
            $matchingBatches($query);
        };

        $products = Product::query()
            ->with(['unit:id,name,unit_code'])
            ->withCount('batches')
            ->withSum(['batches as available_quantity' => $matchingBatches], 'remaining_qty')
            ->when(
                $availability === 'available',
                fn ($query) => $query->whereHas('batches', $positiveMatchingBatches),
            )
            ->when(
                $availability === 'zero',
                fn ($query) => $query->whereDoesntHave('batches', $positiveMatchingBatches),
            )
            ->when(
                $availability === 'all',
                fn ($query) => $query->whereHas('batches', $matchingBatches),
            )
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $products->map(fn (Product $product): array => [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_name' => $product->unit?->name,
            'available_quantity' => BigDecimal::of((string) ($product->available_quantity ?? '0'))->toScale(3)->toString(),
            'minimum_stock_qty' => $product->minimum_stock_qty,
            'batches_count' => $product->batches_count,
            'is_active' => $product->is_active,
        ])->values()]);
    }

    public function batches(Request $request, InventoryAlertQueryService $alerts): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'min:1'],
            'availability' => ['nullable', Rule::in(['available', 'all'])],
            'expiry' => ['nullable', Rule::in(['active', 'expired', 'expiring', 'all'])],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $today = CarbonImmutable::now($this->shopTimezone())->toDateString();
        $query = ProductBatch::query()->with(['product:id,name,unit_id', 'product.unit:id,name,unit_code'])
            ->orderBy('product_id')
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')
            ->orderBy('received_at')
            ->orderBy('id');

        if (isset($validated['product_id'])) {
            $query->where('product_id', $validated['product_id']);
        }

        if (($validated['availability'] ?? 'available') === 'available') {
            $query->where('remaining_qty', '>', 0);
        }

        $expiry = $validated['expiry'] ?? 'active';
        if ($expiry === 'active') {
            $query->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $today));
        } elseif ($expiry === 'expired') {
            $query->whereDate('expiry_date', '<', $today);
        } elseif ($expiry === 'expiring') {
            $batchIds = $alerts->expiryAlerts()
                ->filter(fn (array $alert): bool => $alert['status'] === 'expiring_soon')
                ->map(fn (array $alert): int => (int) $alert['batch']->id)
                ->all();
            $query->whereIn('id', $batchIds);
        }

        $pageSize = (int) ($validated['pageSize'] ?? 20);

        return response()->json($query->paginate($pageSize)->through(
            fn (ProductBatch $batch): array => [
                'id' => $batch->id,
                'product' => [
                    'id' => $batch->product->id,
                    'name' => $batch->product->name,
                    'unit' => $batch->product->unit ? [
                        'id' => $batch->product->unit->id,
                        'name' => $batch->product->unit->name,
                        'unit_code' => $batch->product->unit->unit_code,
                    ] : null,
                ],
                'batch_code' => $batch->batch_code,
                'received_at' => $batch->received_at?->toIso8601String(),
                'manufacturing_date' => $batch->manufacturing_date?->toDateString(),
                'expiry_date' => $batch->expiry_date?->toDateString(),
                'unit_cost' => $batch->unit_cost,
                'remaining_qty' => $batch->remaining_qty,
                'is_expired' => $batch->expiry_date !== null && $batch->expiry_date->toDateString() < $today,
            ],
        ));
    }

    public function movements(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'min:1'],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'movement_type' => ['nullable', Rule::in([
                StockMovement::TYPE_OPENING_STOCK_IN,
                StockMovement::TYPE_PURCHASE_IN,
                StockMovement::TYPE_SALE_OUT,
                StockMovement::TYPE_CUSTOMER_RETURN_IN,
                StockMovement::TYPE_SUPPLIER_RETURN_OUT,
                StockMovement::TYPE_ADJUSTMENT_IN,
                StockMovement::TYPE_ADJUSTMENT_OUT,
                StockMovement::TYPE_DAMAGE_OUT,
                StockMovement::TYPE_EXPIRY_OUT,
            ])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $query = StockMovement::query()->with([
            'product:id,name,unit_id',
            'product.unit:id,name,unit_code',
            'batch:id,product_id,batch_code,expiry_date',
            'actor:id,name',
        ])->orderByDesc('effective_at')->orderByDesc('id');

        foreach (['product_id', 'batch_id', 'movement_type'] as $field) {
            if (isset($validated[$field])) {
                $query->where($field, $validated[$field]);
            }
        }

        if (isset($validated['from'])) {
            $query->whereDate('effective_at', '>=', $validated['from']);
        }
        if (isset($validated['to'])) {
            $query->whereDate('effective_at', '<=', $validated['to']);
        }

        return response()->json($query->paginate((int) ($validated['pageSize'] ?? 20))->through(
            fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'product' => ['id' => $movement->product->id, 'name' => $movement->product->name],
                'batch' => [
                    'id' => $movement->batch->id,
                    'batch_code' => $movement->batch->batch_code,
                    'expiry_date' => $movement->batch->expiry_date?->toDateString(),
                ],
                'movement_type' => $movement->movement_type,
                'direction' => $movement->direction,
                'quantity' => $movement->quantity,
                'effective_at' => $movement->effective_at?->toIso8601String(),
                'source_type' => $movement->source_type,
                'source_id' => $movement->source_id,
                'actor' => $movement->actor ? ['id' => $movement->actor->id, 'name' => $movement->actor->name] : null,
                'metadata' => $movement->metadata,
            ],
        ));
    }

    public function reconciliation(Request $request, StockLedgerReconciliationService $reconciliation): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'mismatches_only' => ['nullable', 'boolean'],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $rows = $reconciliation->inspect((bool) ($validated['mismatches_only'] ?? false));
        $pageSize = (int) ($validated['pageSize'] ?? 20);
        $page = max(1, (int) $request->query('page', 1));
        $total = $rows->count();
        $data = $rows->forPage($page, $pageSize)->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $page,
                'per_page' => $pageSize,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $pageSize)),
                'mismatches' => $rows->where('is_reconciled', false)->count(),
            ],
        ]);
    }

    public function lowStockAlerts(InventoryAlertQueryService $alerts): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        return response()->json(['data' => $alerts->lowStockAlerts()->map(
            fn (array $alert): array => [
                'product_id' => $alert['product']->id,
                'product_name' => $alert['product']->name,
                'available_quantity' => $alert['available_quantity'],
                'minimum_stock_qty' => $alert['minimum_stock_qty'],
                'unit_id' => $alert['product']->unit_id,
            ],
        )]);
    }

    public function expiryAlerts(InventoryAlertQueryService $alerts): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        return response()->json(['data' => $alerts->expiryAlerts()->map(
            fn (array $alert): array => [
                'product_id' => $alert['product']->id,
                'product_name' => $alert['product']->name,
                'batch_id' => $alert['batch']->id,
                'batch_code' => $alert['batch']->batch_code,
                'expiry_date' => $alert['batch']->expiry_date->toDateString(),
                'status' => $alert['status'],
                'effective_alert_days' => $alert['effective_alert_days'],
                'days_until_expiry' => $alert['days_until_expiry'],
                'remaining_qty' => $alert['batch']->remaining_qty,
            ],
        )]);
    }

    public function settings(): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $setting = InventorySetting::query()->first();

        return response()->json(['data' => [
            'default_expiry_alert_days' => $setting?->default_expiry_alert_days ?? 30,
            'default_itc_eligible' => $setting?->default_itc_eligible ?? false,
        ]]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $request->validate([
            'default_expiry_alert_days' => ['required', 'integer', 'between:1,3650'],
            'default_itc_eligible' => ['sometimes', 'boolean'],
        ]);

        $setting = InventorySetting::query()->first();
        if ($setting === null) {
            $setting = new InventorySetting;
            $setting->created_by = $request->user()->id;
        }

        $setting->default_expiry_alert_days = $validated['default_expiry_alert_days'];
        if (array_key_exists('default_itc_eligible', $validated)) {
            $setting->default_itc_eligible = $validated['default_itc_eligible'];
        }
        $setting->updated_by = $request->user()->id;
        $setting->save();

        return response()->json(['data' => [
            'default_expiry_alert_days' => $setting->default_expiry_alert_days,
            'default_itc_eligible' => (bool) $setting->default_itc_eligible,
        ]]);
    }

    private function shopTimezone(): string
    {
        $shop = app(CurrentShop::class)->require();

        return $shop->timezone ?: config('app.timezone', 'UTC');
    }
}
