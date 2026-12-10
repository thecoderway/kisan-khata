<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Domain\Models\InventoryWriteOffDocument;
use App\Modules\Inventory\Domain\Models\InventoryWriteOffItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Services\InventoryDocumentNumberService;
use App\Modules\Inventory\Domain\Services\InventoryWriteOffPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryWriteOffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'posted', 'all'])],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $query = InventoryWriteOffDocument::query()
            ->with(['creator:id,name', 'poster:id,name'])
            ->withCount('items')
            ->orderByDesc('write_off_date')
            ->orderByDesc('id');

        if (($validated['status'] ?? 'all') !== 'all') {
            $query->where('status', $validated['status'] ?? 'all');
        }

        return response()->json($query->paginate((int) ($validated['pageSize'] ?? 20))->through(
            fn (InventoryWriteOffDocument $document): array => $this->data($document),
        ));
    }

    public function store(Request $request, InventoryDocumentNumberService $numbers): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validatePayload($request);

        $document = DB::transaction(function () use ($request, $validated, $numbers): InventoryWriteOffDocument {
            $document = InventoryWriteOffDocument::query()->create([
                'document_number' => $numbers->next('write_off', new \DateTimeImmutable($validated['write_off_date'])),
                'write_off_date' => $validated['write_off_date'],
                'status' => InventoryWriteOffDocument::STATUS_DRAFT,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $this->replaceItems($document, $validated['items']);

            return $document->load(['items.product.unit', 'items.batch']);
        }, 3);

        return response()->json(['data' => $this->data($document, true)], 201);
    }

    public function show(int $writeOff): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $document = InventoryWriteOffDocument::query()
            ->with(['items.product.unit', 'items.batch', 'creator', 'poster'])
            ->findOrFail($writeOff);

        return response()->json(['data' => $this->data($document, true)]);
    }

    public function update(Request $request, int $writeOff): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validatePayload($request);

        $document = DB::transaction(function () use ($request, $writeOff, $validated): InventoryWriteOffDocument {
            $document = InventoryWriteOffDocument::query()->whereKey($writeOff)->lockForUpdate()->firstOrFail();
            if ($document->status !== InventoryWriteOffDocument::STATUS_DRAFT) {
                throw new LogicException('Posted inventory write-off documents cannot be edited.');
            }

            $document->forceFill([
                'write_off_date' => $validated['write_off_date'],
                'notes' => $validated['notes'] ?? null,
                'updated_by' => $request->user()->id,
            ])->save();

            $document->items()->get()->each(fn (InventoryWriteOffItem $item) => $item->delete());
            $this->replaceItems($document, $validated['items']);

            return $document->load(['items.product.unit', 'items.batch', 'creator', 'poster']);
        }, 3);

        return response()->json(['data' => $this->data($document, true)]);
    }

    public function post(Request $request, int $writeOff, InventoryWriteOffPostingService $posting): JsonResponse
    {
        Gate::authorize('create', Product::class);

        return response()->json(['data' => $this->data($posting->post($writeOff, (int) $request->user()->id), true)]);
    }

    private function validatePayload(Request $request): array
    {
        $shopId = (int) $request->user()->shop_id;
        $validated = $request->validate([
            'write_off_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)->where('is_active', true)),
            ],
            'items.*.batch_id' => [
                'required', 'integer',
                Rule::exists('product_batches', 'id')->where(fn ($query) => $query->where('shop_id', $shopId)),
            ],
            'items.*.write_off_type' => ['required', Rule::in(['damage', 'expiry'])],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        foreach ($validated['items'] as $index => $item) {
            $batch = DB::table('product_batches')
                ->where('shop_id', $shopId)
                ->where('id', $item['batch_id'])
                ->where('product_id', $item['product_id'])
                ->first();
            if (! $batch) {
                throw ValidationException::withMessages(["items.{$index}.batch_id" => 'चुना गया बैच इस उत्पाद का नहीं है।']);
            }

            if ($item['write_off_type'] === 'expiry' && (
                $batch->expiry_date === null
                || $batch->expiry_date > $validated['write_off_date']
            )) {
                throw ValidationException::withMessages(["items.{$index}.batch_id" => 'Expiry Write-off के लिए बैच की समाप्ति तारीख Write-off तारीख तक आ चुकी होनी चाहिए।']);
            }
        }

        return $validated;
    }

    private function replaceItems(InventoryWriteOffDocument $document, array $items): void
    {
        foreach ($items as $item) {
            $document->items()->create([
                'product_id' => (int) $item['product_id'],
                'batch_id' => (int) $item['batch_id'],
                'write_off_type' => $item['write_off_type'],
                'quantity' => $item['quantity'],
                'reason' => trim($item['reason']),
            ]);
        }
    }

    private function data(InventoryWriteOffDocument $document, bool $withItems = false): array
    {
        $result = [
            'id' => $document->id,
            'document_number' => $document->document_number,
            'write_off_date' => $document->write_off_date?->toDateString(),
            'status' => $document->status,
            'items_count' => $document->items_count ?? $document->items->count(),
            'notes' => $document->notes,
            'posted_at' => $document->posted_at?->toIso8601String(),
            'created_by' => $document->creator ? ['id' => $document->creator->id, 'name' => $document->creator->name] : null,
            'posted_by' => $document->poster ? ['id' => $document->poster->id, 'name' => $document->poster->name] : null,
        ];

        if ($withItems) {
            $result['items'] = $document->items->map(fn (InventoryWriteOffItem $item): array => [
                'id' => $item->id,
                'product' => $item->product ? ['id' => $item->product->id, 'name' => $item->product->name, 'unit' => $item->product->unit?->name] : null,
                'batch' => $item->batch ? ['id' => $item->batch->id, 'batch_code' => $item->batch->batch_code, 'unit_cost' => $item->batch->unit_cost, 'expiry_date' => $item->batch->expiry_date?->toDateString(), 'remaining_qty' => $item->batch->remaining_qty] : null,
                'write_off_type' => $item->write_off_type,
                'quantity' => $item->quantity,
                'reason' => $item->reason,
            ])->all();
        }

        return $result;
    }
}
