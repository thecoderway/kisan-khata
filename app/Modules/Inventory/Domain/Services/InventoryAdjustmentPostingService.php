<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\InventoryAdjustmentDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryAdjustmentPostingService
{
    public function __construct(
        private readonly StockMovementPostingService $movements,
    ) {}

    public function post(int $documentId, int $actorId): InventoryAdjustmentDocument
    {
        return DB::transaction(function () use ($documentId, $actorId): InventoryAdjustmentDocument {
            $document = InventoryAdjustmentDocument::query()
                ->whereKey($documentId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($document->status === InventoryAdjustmentDocument::STATUS_POSTED) {
                return $document->load(['items.product', 'items.batch']);
            }

            if ($document->status !== InventoryAdjustmentDocument::STATUS_DRAFT) {
                throw new LogicException('Only draft stock adjustment documents can be posted.');
            }

            $items = $document->items()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'स्टॉक एडजस्टमेंट में कम-से-कम एक लाइन आवश्यक है।']);
            }

            $productIds = $items->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw new LogicException('An adjustment item references a product outside the current shop.');
            }

            $shop = app(CurrentShop::class)->require();
            $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
            $effectiveAt = CarbonImmutable::parse($document->adjustment_date->toDateString(), $timezone)->startOfDay();

            $existingBatchIds = $items
                ->where('batch_mode', 'existing_batch')
                ->pluck('batch_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $lockedBatches = ProductBatch::query()
                ->whereIn('id', $existingBatchIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedBatches->count() !== $existingBatchIds->count()) {
                throw new LogicException('An adjustment item references a batch outside the current shop.');
            }

            foreach ($items as $item) {
                $product = $products->get((int) $item->product_id);
                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages(['items' => 'निष्क्रिय उत्पाद का स्टॉक एडजस्टमेंट नहीं किया जा सकता।']);
                }

                $quantity = (string) $item->getRawOriginal('quantity');
                if (preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                    throw ValidationException::withMessages(['items' => 'मात्रा 3 दशमलव तक और शून्य से अधिक होनी चाहिए।']);
                }

                if ($item->adjustment_type === StockMovement::TYPE_ADJUSTMENT_IN && $item->batch_mode === 'new_batch') {
                    $unitCost = (string) $item->getRawOriginal('unit_cost');
                    if (preg_match('/^(?:0|[1-9]\d{0,13})(?:\.\d{1,4})?$/', $unitCost) !== 1) {
                        throw ValidationException::withMessages(['items' => 'नए बैच की लागत 4 दशमलव तक और शून्य या अधिक होनी चाहिए।']);
                    }
                    if ($product->expiry_applicable && $item->expiry_date === null) {
                        throw ValidationException::withMessages(['items' => 'इस उत्पाद के नए बैच की समाप्ति तिथि आवश्यक है।']);
                    }

                    $batchCode = $item->batch_code === null ? null : trim($item->batch_code);
                    $identityKey = $batchCode === null || $batchCode === ''
                        ? 'AUTO-ADJ-'.$document->id.'-'.$item->id
                        : $batchCode;

                    $batch = ProductBatch::query()
                        ->where('product_id', $product->id)
                        ->where('identity_key', $identityKey)
                        ->where('unit_cost', $unitCost)
                        ->lockForUpdate()
                        ->first();

                    if ($batch !== null) {
                        throw ValidationException::withMessages(['items' => 'इस उत्पाद का यही बैच और लागत पहले से मौजूद है।']);
                    }

                    $batch = ProductBatch::query()->create([
                        'product_id' => $product->id,
                        'batch_code' => $batchCode === '' ? null : $batchCode,
                        'identity_key' => $identityKey,
                        'received_at' => $effectiveAt,
                        'manufacturing_date' => $item->manufacturing_date,
                        'expiry_date' => $item->expiry_date,
                        'unit_cost' => $unitCost,
                        'remaining_qty' => '0.000',
                        'created_from_type' => 'adjustment',
                        'created_from_id' => $document->id,
                        'created_from_line_id' => $item->id,
                        'created_by' => $actorId,
                    ]);
                    $item->forceFill(['batch_id' => $batch->id])->save();
                } else {
                    $batch = $lockedBatches->get((int) $item->batch_id);
                    if (! $batch || (int) $batch->product_id !== (int) $product->id) {
                        throw ValidationException::withMessages(['items' => 'चुना गया बैच इस उत्पाद का नहीं है।']);
                    }
                    if ($item->adjustment_type === StockMovement::TYPE_ADJUSTMENT_IN && $item->batch_mode !== 'existing_batch') {
                        throw ValidationException::withMessages(['items' => 'स्टॉक बढ़ाने के लिए सही बैच विकल्प चुनें।']);
                    }
                    if ($item->adjustment_type === StockMovement::TYPE_ADJUSTMENT_OUT && $item->batch_mode !== 'existing_batch') {
                        throw ValidationException::withMessages(['items' => 'स्टॉक घटाने के लिए मौजूदा बैच चुनना आवश्यक है।']);
                    }
                }

                $idempotencyKey = hash('sha256', implode('|', [
                    'inventory_adjustment.post', $document->shop_id, $document->id, $item->id,
                ]));

                $this->movements->post(
                    (int) $product->id,
                    (int) $batch->id,
                    $item->adjustment_type,
                    $quantity,
                    $effectiveAt,
                    'adjustment',
                    (int) $document->id,
                    (int) $item->id,
                    $actorId,
                    $idempotencyKey,
                    [
                        'document_number' => $document->document_number,
                        'reason' => $document->reason,
                    ],
                );
            }

            $document->forceFill([
                'status' => InventoryAdjustmentDocument::STATUS_POSTED,
                'posted_at' => now(),
                'posted_by' => $actorId,
                'updated_by' => $actorId,
            ])->save();

            return $document->load(['items.product', 'items.batch']);
        }, 3);
    }
}
