<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\OpeningStockDocument;
use App\Modules\Inventory\Domain\Models\OpeningStockItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\PurchaseItem;
use App\Modules\Inventory\Domain\Services\InventoryDocumentNumberService;
use App\Modules\Inventory\Domain\Services\OpeningStockPostingService;
use App\Modules\Inventory\Domain\Services\PurchasePostingService;
use App\Modules\Inventory\Domain\Services\PurchaseTaxCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryDocumentController extends Controller
{
    public function purchases(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $query = Purchase::query()->with(['supplier:id,name', 'creator:id,name', 'poster:id,name'])
            ->withCount('items')->orderByDesc('purchase_date')->orderByDesc('id');

        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status'] ?? 'all');
        }
        if (isset($validated['from'])) {
            $query->whereDate('purchase_date', '>=', $validated['from']);
        }
        if (isset($validated['to'])) {
            $query->whereDate('purchase_date', '<=', $validated['to']);
        }

        return response()->json($query->paginate((int) ($validated['pageSize'] ?? 20))->through(
            fn (Purchase $purchase): array => $this->purchaseData($purchase),
        ));
    }

    public function createPurchase(Request $request, InventoryDocumentNumberService $numbers, PurchaseTaxCalculator $taxCalculator): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validateDocument($request, true);

        $purchase = DB::transaction(function () use ($request, $validated, $numbers, $taxCalculator): Purchase {
            $date = new \DateTimeImmutable($validated['purchase_date']);
            $purchase = Purchase::query()->create([
                'supplier_id' => $validated['supplier_id'] ?? null,
                'document_number' => $numbers->next('purchase', $date),
                'purchase_date' => $validated['purchase_date'],
                'status' => Purchase::STATUS_DRAFT,
                'notes' => $validated['notes'] ?? null,
                'itc_eligible' => $validated['itc_eligible'] ?? (bool) (InventorySetting::query()->first()?->default_itc_eligible ?? false),
                'invoice_total' => $validated['invoice_total'] ?? '0.00',
                'invoice_total_manual' => (bool) ($validated['invoice_total_manual'] ?? false),
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->replacePurchaseItems($purchase, $validated['items']);
            $taxCalculator->recalculate($purchase->load('items'), (bool) $purchase->itc_eligible);

            return $purchase->load(['items.product', 'supplier']);
        }, 3);

        return response()->json(['data' => $this->purchaseData($purchase, true)], 201);
    }

    public function showPurchase(int $purchase): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $model = Purchase::query()->with(['items.product.unit', 'items.batch', 'supplier', 'creator', 'poster'])->findOrFail($purchase);

        return response()->json(['data' => $this->purchaseData($model, true)]);
    }

    public function updatePurchase(Request $request, int $purchase, PurchaseTaxCalculator $taxCalculator): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validateDocument($request, true);

        $model = DB::transaction(function () use ($request, $purchase, $validated, $taxCalculator): Purchase {
            $model = Purchase::query()->whereKey($purchase)->lockForUpdate()->firstOrFail();
            if ($model->status !== Purchase::STATUS_DRAFT) {
                throw new LogicException('Posted purchases cannot be edited.');
            }

            $model->forceFill([
                'supplier_id' => $validated['supplier_id'] ?? null,
                'purchase_date' => $validated['purchase_date'],
                'notes' => $validated['notes'] ?? null,
                'itc_eligible' => $validated['itc_eligible'] ?? (bool) ($model->itc_eligible ?? InventorySetting::query()->first()?->default_itc_eligible ?? false),
                'invoice_total' => ($validated['invoice_total_manual'] ?? false) ? ($validated['invoice_total'] ?? '0.00') : '0.00',
                'invoice_total_manual' => (bool) ($validated['invoice_total_manual'] ?? false),
                'updated_by' => $request->user()->id,
            ])->save();

            $model->items()->get()->each(fn (PurchaseItem $item) => $item->delete());
            $this->replacePurchaseItems($model, $validated['items']);
            $taxCalculator->recalculate($model->load('items'), (bool) $model->itc_eligible);

            return $model->load(['items.product.unit', 'items.batch', 'supplier', 'creator', 'poster']);
        }, 3);

        return response()->json(['data' => $this->purchaseData($model, true)]);
    }

    public function postPurchase(Request $request, int $purchase, PurchasePostingService $posting): JsonResponse
    {
        Gate::authorize('create', Product::class);

        return response()->json(['data' => $this->purchaseData($posting->post($purchase, (int) $request->user()->id), true)]);
    }

    public function openingStocks(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $query = OpeningStockDocument::query()->with(['creator:id,name', 'poster:id,name'])
            ->withCount('items')->orderByDesc('stock_date')->orderByDesc('id');

        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status'] ?? 'all');
        }
        if (isset($validated['from'])) {
            $query->whereDate('stock_date', '>=', $validated['from']);
        }
        if (isset($validated['to'])) {
            $query->whereDate('stock_date', '<=', $validated['to']);
        }

        return response()->json($query->paginate((int) ($validated['pageSize'] ?? 20))->through(
            fn (OpeningStockDocument $document): array => $this->openingStockData($document),
        ));
    }

    public function createOpeningStock(Request $request, InventoryDocumentNumberService $numbers): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validateDocument($request, false);

        $document = DB::transaction(function () use ($request, $validated, $numbers): OpeningStockDocument {
            $date = new \DateTimeImmutable($validated['stock_date']);
            $document = OpeningStockDocument::query()->create([
                'document_number' => $numbers->next('opening_stock', $date),
                'stock_date' => $validated['stock_date'],
                'status' => OpeningStockDocument::STATUS_DRAFT,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->replaceOpeningItems($document, $validated['items']);

            return $document->load('items.product.unit');
        }, 3);

        return response()->json(['data' => $this->openingStockData($document, true)], 201);
    }

    public function showOpeningStock(int $openingStock): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $document = OpeningStockDocument::query()->with(['items.product.unit', 'items.batch', 'creator', 'poster'])->findOrFail($openingStock);

        return response()->json(['data' => $this->openingStockData($document, true)]);
    }

    public function updateOpeningStock(Request $request, int $openingStock): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validateDocument($request, false);

        $document = DB::transaction(function () use ($request, $openingStock, $validated): OpeningStockDocument {
            $document = OpeningStockDocument::query()->whereKey($openingStock)->lockForUpdate()->firstOrFail();
            if ($document->status !== OpeningStockDocument::STATUS_DRAFT) {
                throw new LogicException('Posted opening stock documents cannot be edited.');
            }

            $document->forceFill([
                'stock_date' => $validated['stock_date'],
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $request->user()->id,
            ])->save();

            $document->items()->get()->each(fn (OpeningStockItem $item) => $item->delete());
            $this->replaceOpeningItems($document, $validated['items']);

            return $document->load(['items.product.unit', 'items.batch', 'creator', 'poster']);
        }, 3);

        return response()->json(['data' => $this->openingStockData($document, true)]);
    }

    public function postOpeningStock(Request $request, int $openingStock, OpeningStockPostingService $posting): JsonResponse
    {
        Gate::authorize('create', Product::class);

        return response()->json(['data' => $this->openingStockData($posting->post($openingStock, (int) $request->user()->id), true)]);
    }

    private function validateDocument(Request $request, bool $purchase): array
    {
        $shopId = (int) $request->user()->shop_id;
        $rules = [
            'notes' => ['nullable', 'string', 'max:5000'],
            'items.*.cgst_rate' => ['sometimes', 'numeric', 'decimal:0,2', 'between:0,100'],
            'items.*.sgst_rate' => ['sometimes', 'numeric', 'decimal:0,2', 'between:0,100'],
            'items.*.igst_rate' => ['sometimes', 'numeric', 'decimal:0,2', 'between:0,100'],
            'items.*.cgst_amount' => ['sometimes', 'numeric', 'min:0'],
            'items.*.sgst_amount' => ['sometimes', 'numeric', 'min:0'],
            'items.*.igst_amount' => ['sometimes', 'numeric', 'min:0'],
            'items.*.taxable_amount' => ['sometimes', 'numeric', 'min:0'],
            'invoice_total' => ['sometimes', 'numeric', 'min:0'],
            'invoice_total_manual' => ['sometimes', 'boolean'],
            'itc_eligible' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)->where('is_active', true)),
            ],
            'items.*.batch_code' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'regex:/^(?:0|[1-9]\d{0,13})(?:\.\d{1,4})?$/', 'numeric', 'min:0'],
            'items.*.manufacturing_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($purchase) {
            $rules['purchase_date'] = ['required', 'date_format:Y-m-d'];
            $rules['supplier_id'] = [
                'nullable', 'integer',
                Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)->where('is_active', true)),
            ];
        } else {
            $rules['stock_date'] = ['required', 'date_format:Y-m-d'];
        }

        $validated = $request->validate($rules);
        if ($purchase && ($validated['invoice_total_manual'] ?? false)
            && ! isset($validated['invoice_total'])) {
            throw ValidationException::withMessages([
                'invoice_total' => 'Manual Invoice Total चुनने पर बिल की कुल राशि दर्ज करना आवश्यक है।',
            ]);
        }

        if ($purchase) {
            foreach ($validated['items'] as $index => $item) {
                $cgstRate = (float) ($item['cgst_rate'] ?? 0);
                $sgstRate = (float) ($item['sgst_rate'] ?? 0);
                $igstRate = (float) ($item['igst_rate'] ?? 0);
                if ($igstRate > 0 && ($cgstRate > 0 || $sgstRate > 0)) {
                    throw ValidationException::withMessages(["items.{$index}.igst_rate" => 'एक line में IGST या CGST + SGST में से एक ही लागू करें।']);
                }
                if ($cgstRate !== $sgstRate) {
                    throw ValidationException::withMessages(["items.{$index}.sgst_rate" => 'CGST और SGST की दर समान होनी चाहिए।']);
                }
                if (($cgstRate === 0.0) !== ($sgstRate === 0.0)) {
                    throw ValidationException::withMessages(["items.{$index}.sgst_rate" => 'CGST और SGST की दरें साथ में दर्ज करें।']);
                }
            }
        }

        $seenBatches = [];

        foreach ($validated['items'] as $index => $item) {
            $batchCode = isset($item['batch_code']) ? trim($item['batch_code']) : '';

            if ($batchCode === '') {
                continue;
            }

            $identity = (string) $item['product_id']."\0".$batchCode;
            if (isset($seenBatches[$identity])) {
                throw ValidationException::withMessages([
                    "items.{$index}.batch_code" => 'एक ही दस्तावेज़ में एक product का batch code दोबारा न जोड़ें। एक ही batch की मात्रा एक line में दर्ज करें।',
                ]);
            }

            $seenBatches[$identity] = true;
        }

        return $validated;
    }

    private function replacePurchaseItems(Purchase $purchase, array $items): void
    {
        foreach ($items as $item) {
            $purchase->items()->create($this->normalizePurchaseItem($item));
        }
    }

    private function replaceOpeningItems(OpeningStockDocument $document, array $items): void
    {
        foreach ($items as $item) {
            $document->items()->create($this->normalizeItem($item));
        }
    }

    private function normalizePurchaseItem(array $item): array
    {
        return array_merge($this->normalizeItem($item), [
            'taxable_amount' => $item['taxable_amount'] ?? '0.00',
            'cgst_rate' => $item['cgst_rate'] ?? '0.00',
            'cgst_amount' => $item['cgst_amount'] ?? '0.00',
            'sgst_rate' => $item['sgst_rate'] ?? '0.00',
            'sgst_amount' => $item['sgst_amount'] ?? '0.00',
            'igst_rate' => $item['igst_rate'] ?? '0.00',
            'igst_amount' => $item['igst_amount'] ?? '0.00',
        ]);
    }

    private function normalizeItem(array $item): array
    {
        return [
            'product_id' => (int) $item['product_id'],
            'batch_code' => isset($item['batch_code']) ? (trim($item['batch_code']) ?: null) : null,
            'quantity' => $item['quantity'],
            'unit_cost' => $item['unit_cost'],
            'manufacturing_date' => $item['manufacturing_date'] ?? null,
            'expiry_date' => $item['expiry_date'] ?? null,
        ];
    }

    private function purchaseData(Purchase $purchase, bool $withItems = false): array
    {
        $data = [
            'id' => $purchase->id,
            'document_number' => $purchase->document_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'status' => $purchase->status,
            'supplier' => $purchase->supplier ? ['id' => $purchase->supplier->id, 'name' => $purchase->supplier->name] : null,
            'items_count' => $purchase->items_count ?? $purchase->items->count(),
            'notes' => $purchase->notes,
            'itc_eligible' => $purchase->itc_eligible,
            'itc_eligible_snapshot' => $purchase->itc_eligible_snapshot,
            'taxable_total' => $purchase->taxable_total,
            'cgst_total' => $purchase->cgst_total,
            'sgst_total' => $purchase->sgst_total,
            'igst_total' => $purchase->igst_total,
            'invoice_total' => $purchase->invoice_total,
            'invoice_total_manual' => (bool) $purchase->invoice_total_manual,
            'posted_at' => $purchase->posted_at?->toIso8601String(),
            'created_by' => $purchase->creator ? ['id' => $purchase->creator->id, 'name' => $purchase->creator->name] : null,
            'posted_by' => $purchase->poster ? ['id' => $purchase->poster->id, 'name' => $purchase->poster->name] : null,
        ];

        if ($withItems) {
            $data['items'] = $purchase->items->map(fn (PurchaseItem $item): array => [
                'id' => $item->id,
                'product' => $item->product ? ['id' => $item->product->id, 'name' => $item->product->name, 'unit' => $item->product->unit?->name] : null,
                'batch_id' => $item->batch_id,
                'batch_code' => $item->batch_code,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'taxable_amount' => $item->taxable_amount,
                'cgst_rate' => $item->cgst_rate,
                'cgst_amount' => $item->cgst_amount,
                'sgst_rate' => $item->sgst_rate,
                'sgst_amount' => $item->sgst_amount,
                'igst_rate' => $item->igst_rate,
                'igst_amount' => $item->igst_amount,
                'manufacturing_date' => $item->manufacturing_date?->toDateString(),
                'expiry_date' => $item->expiry_date?->toDateString(),
            ])->all();
        }

        return $data;
    }

    private function openingStockData(OpeningStockDocument $document, bool $withItems = false): array
    {
        $data = [
            'id' => $document->id,
            'document_number' => $document->document_number,
            'stock_date' => $document->stock_date?->toDateString(),
            'status' => $document->status,
            'items_count' => $document->items_count ?? $document->items->count(),
            'notes' => $document->notes,
            'posted_at' => $document->posted_at?->toIso8601String(),
            'created_by' => $document->creator ? ['id' => $document->creator->id, 'name' => $document->creator->name] : null,
            'posted_by' => $document->poster ? ['id' => $document->poster->id, 'name' => $document->poster->name] : null,
        ];

        if ($withItems) {
            $data['items'] = $document->items->map(fn (OpeningStockItem $item): array => [
                'id' => $item->id,
                'product' => $item->product ? ['id' => $item->product->id, 'name' => $item->product->name, 'unit' => $item->product->unit?->name] : null,
                'batch_id' => $item->batch_id,
                'batch_code' => $item->batch_code,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'manufacturing_date' => $item->manufacturing_date?->toDateString(),
                'expiry_date' => $item->expiry_date?->toDateString(),
            ])->all();
        }

        return $data;
    }
}
