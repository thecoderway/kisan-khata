<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Domain\Models\InventorySupplierReturnDocument;
use App\Modules\Inventory\Domain\Models\InventorySupplierReturnItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\Supplier;
use App\Modules\Inventory\Domain\Services\InventoryDocumentNumberService;
use App\Modules\Inventory\Domain\Services\InventorySupplierReturnPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventorySupplierReturnController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);
        $query = InventorySupplierReturnDocument::query()
            ->with(['supplier', 'creator:id,name', 'poster:id,name'])
            ->withCount('items')->orderByDesc('return_date')->orderByDesc('id');
        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status'] ?? 'all');
        }
        return response()->json($query->paginate((int) ($validated['pageSize'] ?? 20))->through(
            fn (InventorySupplierReturnDocument $document): array => $this->data($document),
        ));
    }

    public function store(Request $request, InventoryDocumentNumberService $numbers): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validatePayload($request);
        $document = DB::transaction(function () use ($request, $validated, $numbers): InventorySupplierReturnDocument {
            $supplier = Supplier::query()->whereKey($validated['supplier_id'])->lockForUpdate()->firstOrFail();
            if (! $supplier->is_active) {
                throw ValidationException::withMessages(['supplier_id' => 'नया Supplier Return केवल सक्रिय Supplier के लिए बनाया जा सकता है।']);
            }
            $document = InventorySupplierReturnDocument::query()->create([
                'supplier_id' => $supplier->id,
                'supplier_name_snapshot' => $supplier->name,
                'document_number' => $numbers->next('supplier_return', new \DateTimeImmutable($validated['return_date'])),
                'return_date' => $validated['return_date'],
                'status' => InventorySupplierReturnDocument::STATUS_DRAFT,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->replaceItems($document, $validated['items']);
            return $document->load(['supplier', 'items.product.unit', 'items.batch', 'items.purchase']);
        }, 3);
        return response()->json(['data' => $this->data($document, true)], 201);
    }

    public function show(int $supplierReturn): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $document = InventorySupplierReturnDocument::query()
            ->with(['supplier', 'items.product.unit', 'items.batch', 'items.purchase', 'creator', 'poster'])
            ->findOrFail($supplierReturn);
        return response()->json(['data' => $this->data($document, true)]);
    }

    public function update(Request $request, int $supplierReturn): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validatePayload($request);
        $document = DB::transaction(function () use ($request, $supplierReturn, $validated): InventorySupplierReturnDocument {
            $document = InventorySupplierReturnDocument::query()->whereKey($supplierReturn)->lockForUpdate()->firstOrFail();
            if ($document->status !== InventorySupplierReturnDocument::STATUS_DRAFT) {
                throw new LogicException('Posted supplier returns cannot be edited.');
            }
            $supplier = Supplier::query()->whereKey($validated['supplier_id'])->lockForUpdate()->firstOrFail();
            if (! $supplier->is_active) {
                throw ValidationException::withMessages(['supplier_id' => 'नया Supplier Return केवल सक्रिय Supplier के लिए बनाया जा सकता है।']);
            }
            $document->forceFill([
                'supplier_id' => $supplier->id,
                'supplier_name_snapshot' => $supplier->name,
                'return_date' => $validated['return_date'],
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $request->user()->id,
            ])->save();
            $document->items()->get()->each(fn (InventorySupplierReturnItem $item) => $item->delete());
            $this->replaceItems($document, $validated['items']);
            return $document->load(['supplier', 'items.product.unit', 'items.batch', 'items.purchase', 'creator', 'poster']);
        }, 3);
        return response()->json(['data' => $this->data($document, true)]);
    }

    public function post(Request $request, int $supplierReturn, InventorySupplierReturnPostingService $posting): JsonResponse
    {
        Gate::authorize('create', Product::class);
        return response()->json(['data' => $this->data($posting->post($supplierReturn, (int) $request->user()->id), true)]);
    }

    private function validatePayload(Request $request): array
    {
        $shopId = (int) $request->user()->shop_id;
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)->where('is_active', true))],
            'return_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.purchase_id' => ['required', 'integer', Rule::exists('purchases', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)->where('status', Purchase::STATUS_POSTED))],
            'items.*.purchase_item_id' => ['required', 'integer', Rule::exists('purchase_items', 'id')->where('shop_id', $shopId)],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('shop_id', $shopId)],
            'items.*.batch_id' => ['required', 'integer', Rule::exists('product_batches', 'id')->where('shop_id', $shopId)],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $seenPurchaseLines = [];
        foreach ($validated['items'] as $index => $item) {
            $lineKey = (string) $item['purchase_item_id'];
            if (isset($seenPurchaseLines[$lineKey])) {
                throw ValidationException::withMessages([
                    "items.{$index}.purchase_item_id" => 'एक Purchase line को एक Supplier Return में दोबारा न जोड़ें। मात्रा एक ही line में जोड़ें।',
                ]);
            }
            $seenPurchaseLines[$lineKey] = true;

            $purchase = DB::table('purchases')->where('shop_id', $shopId)->where('id', $item['purchase_id'])->first();
            $purchaseItem = DB::table('purchase_items')->where('shop_id', $shopId)->where('id', $item['purchase_item_id'])->first();
            $batch = DB::table('product_batches')->where('shop_id', $shopId)->where('id', $item['batch_id'])->first();
            if (! $purchase || (int) $purchase->supplier_id !== (int) $validated['supplier_id']
                || ! $purchaseItem || ! $batch
                || (int) $purchaseItem->purchase_id !== (int) $purchase->id
                || (int) $purchaseItem->product_id !== (int) $item['product_id']
                || (int) $purchaseItem->batch_id !== (int) $batch->id
                || (int) $batch->product_id !== (int) $item['product_id']
                || $batch->created_from_type !== 'purchase'
                || (int) $batch->created_from_id !== (int) $purchase->id
                || (int) $batch->created_from_line_id !== (int) $purchaseItem->id) {
                throw ValidationException::withMessages(["items.{$index}.batch_id" => 'केवल चुनी गई Purchase की मूल प्राप्ति वाला बैच लौटाया जा सकता है।']);
            }
        }
        return $validated;
    }

    private function replaceItems(InventorySupplierReturnDocument $document, array $items): void
    {
        foreach ($items as $item) {
            $document->items()->create([
                'purchase_id' => (int) $item['purchase_id'],
                'purchase_item_id' => (int) $item['purchase_item_id'],
                'product_id' => (int) $item['product_id'],
                'batch_id' => (int) $item['batch_id'],
                'quantity' => $item['quantity'],
                'reason' => isset($item['reason']) ? trim($item['reason']) : null,
            ]);
        }
    }

    private function data(InventorySupplierReturnDocument $document, bool $withItems = false): array
    {
        $result = [
            'id' => $document->id,
            'document_number' => $document->document_number,
            'return_date' => $document->return_date?->toDateString(),
            'status' => $document->status,
            'supplier' => ['id' => $document->supplier_id, 'name' => $document->supplier_name_snapshot],
            'items_count' => $document->items_count ?? $document->items->count(),
            'notes' => $document->notes,
            'posted_at' => $document->posted_at?->toIso8601String(),
            'created_by' => $document->creator ? ['id' => $document->creator->id, 'name' => $document->creator->name] : null,
            'posted_by' => $document->poster ? ['id' => $document->poster->id, 'name' => $document->poster->name] : null,
        ];
        if ($withItems) {
            $result['items'] = $document->items->map(fn (InventorySupplierReturnItem $item): array => [
                'id' => $item->id,
                'purchase_id' => $item->purchase_id,
                'purchase_item_id' => $item->purchase_item_id,
                'product' => $item->product ? ['id' => $item->product->id, 'name' => $item->product->name, 'unit' => $item->product->unit?->name] : null,
                'batch' => $item->batch ? ['id' => $item->batch->id, 'batch_code' => $item->batch->batch_code, 'remaining_qty' => $item->batch->remaining_qty] : null,
                'quantity' => $item->quantity,
                'reason' => $item->reason,
            ])->all();
        }
        return $result;
    }
}
