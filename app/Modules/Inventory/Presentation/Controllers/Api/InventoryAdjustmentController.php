<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Domain\Models\InventoryAdjustmentDocument;
use App\Modules\Inventory\Domain\Models\InventoryAdjustmentItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\InventoryAdjustmentPostingService;
use App\Modules\Inventory\Domain\Services\InventoryDocumentNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryAdjustmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $query = InventoryAdjustmentDocument::query()
            ->with(['creator:id,name', 'poster:id,name'])
            ->withCount('items')
            ->orderByDesc('adjustment_date')
            ->orderByDesc('id');

        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status'] ?? 'all');
        }

        return response()->json($query->paginate((int) ($validated['pageSize'] ?? 20))->through(
            fn (InventoryAdjustmentDocument $document): array => $this->data($document),
        ));
    }

    public function store(Request $request, InventoryDocumentNumberService $numbers): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validatePayload($request);

        $document = DB::transaction(function () use ($request, $validated, $numbers): InventoryAdjustmentDocument {
            $document = InventoryAdjustmentDocument::query()->create([
                'document_number' => $numbers->next('adjustment', new \DateTimeImmutable($validated['adjustment_date'])),
                'adjustment_date' => $validated['adjustment_date'],
                'status' => InventoryAdjustmentDocument::STATUS_DRAFT,
                'reason' => trim($validated['reason']),
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->replaceItems($document, $validated['items']);

            return $document->load(['items.product.unit', 'items.batch']);
        }, 3);

        return response()->json(['data' => $this->data($document, true)], 201);
    }

    public function show(int $adjustment): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $document = InventoryAdjustmentDocument::query()
            ->with(['items.product.unit', 'items.batch', 'creator', 'poster'])
            ->findOrFail($adjustment);

        return response()->json(['data' => $this->data($document, true)]);
    }

    public function update(Request $request, int $adjustment): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validatePayload($request);

        $document = DB::transaction(function () use ($request, $adjustment, $validated): InventoryAdjustmentDocument {
            $document = InventoryAdjustmentDocument::query()->whereKey($adjustment)->lockForUpdate()->firstOrFail();
            if ($document->status !== InventoryAdjustmentDocument::STATUS_DRAFT) {
                throw new LogicException('Posted stock adjustment documents cannot be edited.');
            }

            $document->forceFill([
                'adjustment_date' => $validated['adjustment_date'],
                'reason' => trim($validated['reason']),
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $request->user()->id,
            ])->save();

            $document->items()->get()->each(fn (InventoryAdjustmentItem $item) => $item->delete());
            $this->replaceItems($document, $validated['items']);

            return $document->load(['items.product.unit', 'items.batch', 'creator', 'poster']);
        }, 3);

        return response()->json(['data' => $this->data($document, true)]);
    }

    public function post(Request $request, int $adjustment, InventoryAdjustmentPostingService $posting): JsonResponse
    {
        Gate::authorize('create', Product::class);

        return response()->json(['data' => $this->data($posting->post($adjustment, (int) $request->user()->id), true)]);
    }

    private function validatePayload(Request $request): array
    {
        $shopId = (int) $request->user()->shop_id;
        $validated = $request->validate([
            'adjustment_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)),
            ],
            'items.*.adjustment_type' => ['required', Rule::in([StockMovement::TYPE_ADJUSTMENT_IN, StockMovement::TYPE_ADJUSTMENT_OUT])],
            'items.*.batch_mode' => ['required', Rule::in(['existing_batch', 'new_batch'])],
            'items.*.batch_id' => [
                'nullable', 'integer',
                Rule::exists('product_batches', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)),
            ],
            'items.*.batch_code' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['nullable', 'regex:/^(?:0|[1-9]\d{0,13})(?:\.\d{1,4})?$/', 'numeric', 'min:0'],
            'items.*.manufacturing_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        foreach ($validated['items'] as $index => $item) {
            $isNewBatchIn = $item['adjustment_type'] === StockMovement::TYPE_ADJUSTMENT_IN
                && $item['batch_mode'] === 'new_batch';

            if ($isNewBatchIn) {
                if (! isset($item['unit_cost'])) {
                    throw ValidationException::withMessages(["items.{$index}.unit_cost" => 'नए बैच की प्रति इकाई लागत आवश्यक है।']);
                }
                if (isset($item['batch_id'])) {
                    throw ValidationException::withMessages(["items.{$index}.batch_id" => 'नए बैच के लिए मौजूदा बैच ID न भेजें।']);
                }
            } else {
                if (! isset($item['batch_id'])) {
                    throw ValidationException::withMessages(["items.{$index}.batch_id" => 'मौजूदा बैच चुनना आवश्यक है।']);
                }
                if ($item['batch_mode'] !== 'existing_batch') {
                    throw ValidationException::withMessages(["items.{$index}.batch_mode" => 'इस adjustment के लिए मौजूदा बैच चुनें।']);
                }
                if (isset($item['unit_cost']) || isset($item['batch_code']) || isset($item['expiry_date']) || isset($item['manufacturing_date'])) {
                    throw ValidationException::withMessages(["items.{$index}" => 'मौजूदा बैच की लागत या पहचान संबंधी जानकारी बदलना अनुमत नहीं है।']);
                }
            }
        }

        return $validated;
    }

    private function replaceItems(InventoryAdjustmentDocument $document, array $items): void
    {
        foreach ($items as $item) {
            $document->items()->create([
                'product_id' => (int) $item['product_id'],
                'adjustment_type' => $item['adjustment_type'],
                'batch_mode' => $item['batch_mode'],
                'batch_id' => $item['batch_id'] ?? null,
                'batch_code' => isset($item['batch_code']) ? (trim($item['batch_code']) ?: null) : null,
                'quantity' => $item['quantity'],
                'unit_cost' => $item['unit_cost'] ?? null,
                'manufacturing_date' => $item['manufacturing_date'] ?? null,
                'expiry_date' => $item['expiry_date'] ?? null,
            ]);
        }
    }

    private function data(InventoryAdjustmentDocument $document, bool $withItems = false): array
    {
        $result = [
            'id' => $document->id,
            'document_number' => $document->document_number,
            'adjustment_date' => $document->adjustment_date?->toDateString(),
            'status' => $document->status,
            'reason' => $document->reason,
            'notes' => $document->notes,
            'items_count' => $document->items_count ?? $document->items->count(),
            'posted_at' => $document->posted_at?->toIso8601String(),
            'created_by' => $document->creator ? ['id' => $document->creator->id, 'name' => $document->creator->name] : null,
            'posted_by' => $document->poster ? ['id' => $document->poster->id, 'name' => $document->poster->name] : null,
        ];

        if ($withItems) {
            $result['items'] = $document->items->map(fn (InventoryAdjustmentItem $item): array => [
                'id' => $item->id,
                'product' => $item->product ? ['id' => $item->product->id, 'name' => $item->product->name, 'unit' => $item->product->unit?->name] : null,
                'adjustment_type' => $item->adjustment_type,
                'batch_mode' => $item->batch_mode,
                'batch_id' => $item->batch_id,
                'batch' => $item->batch ? ['id' => $item->batch->id, 'batch_code' => $item->batch->batch_code, 'unit_cost' => $item->batch->unit_cost] : null,
                'batch_code' => $item->batch_code,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'manufacturing_date' => $item->manufacturing_date?->toDateString(),
                'expiry_date' => $item->expiry_date?->toDateString(),
            ])->all();
        }

        return $result;
    }
}
