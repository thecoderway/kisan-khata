<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\InventoryWriteOffDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryWriteOffPostingService
{
    public function __construct(
        private readonly StockMovementPostingService $movements,
    ) {}

    public function post(int $documentId, int $actorId): InventoryWriteOffDocument
    {
        return DB::transaction(function () use ($documentId, $actorId): InventoryWriteOffDocument {
            $document = InventoryWriteOffDocument::query()
                ->whereKey($documentId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($document->status === InventoryWriteOffDocument::STATUS_POSTED) {
                return $document->load(['items.product', 'items.batch']);
            }

            if ($document->status !== InventoryWriteOffDocument::STATUS_DRAFT) {
                throw new LogicException('Only draft inventory write-off documents can be posted.');
            }

            $items = $document->items()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Write-off में कम-से-कम एक आइटम आवश्यक है।']);
            }

            $productIds = $items->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $products = Product::query()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== $productIds->count()) {
                throw new LogicException('A write-off item references a product outside the current shop.');
            }

            $batchIds = $items->pluck('batch_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $batches = ProductBatch::query()->whereIn('id', $batchIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($batches->count() !== $batchIds->count()) {
                throw new LogicException('A write-off item references a batch outside the current shop.');
            }

            $shop = app(CurrentShop::class)->require();
            $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
            $effectiveAt = CarbonImmutable::parse($document->write_off_date->toDateString(), $timezone)->startOfDay();

            foreach ($items as $item) {
                $product = $products->get((int) $item->product_id);
                $batch = $batches->get((int) $item->batch_id);

                if (! $product || ! $product->is_active || ! $batch || (int) $batch->product_id !== (int) $product->id) {
                    throw ValidationException::withMessages(['items' => 'चुना गया उत्पाद या बैच मान्य नहीं है।']);
                }

                $quantity = (string) $item->getRawOriginal('quantity');
                if (preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity) !== 1 || (float) $quantity <= 0) {
                    throw ValidationException::withMessages(['items' => 'मात्रा 3 दशमलव तक और शून्य से अधिक होनी चाहिए।']);
                }

                if ($item->write_off_type === 'expiry') {
                    if ($batch->expiry_date === null || $batch->expiry_date->toDateString() > $document->write_off_date->toDateString()) {
                        throw ValidationException::withMessages(['items' => 'Expiry write-off के लिए बैच की समाप्ति तारीख write-off तारीख तक आ चुकी होनी चाहिए।']);
                    }
                }

                $movementType = $item->write_off_type === 'damage'
                    ? StockMovement::TYPE_DAMAGE_OUT
                    : StockMovement::TYPE_EXPIRY_OUT;
                $idempotencyKey = hash('sha256', implode('|', [
                    'inventory_write_off.post', $document->shop_id, $document->id, $item->id,
                ]));

                try {
                    $this->movements->post(
                        (int) $product->id,
                        (int) $batch->id,
                        $movementType,
                        $quantity,
                        $effectiveAt,
                        'inventory_write_off',
                        (int) $document->id,
                        (int) $item->id,
                        $actorId,
                        $idempotencyKey,
                        [
                            'document_number' => $document->document_number,
                            'write_off_type' => $item->write_off_type,
                            'reason' => $item->reason,
                        ],
                    );
                } catch (LogicException $exception) {
                    if (! str_contains($exception->getMessage(), 'Insufficient non-negative batch stock')) {
                        throw $exception;
                    }

                    throw ValidationException::withMessages([
                        'items' => 'चुने गए बैच में इतनी मात्रा उपलब्ध नहीं है।',
                    ]);
                }
            }

            $document->forceFill([
                'status' => InventoryWriteOffDocument::STATUS_POSTED,
                'posted_at' => now(),
                'posted_by' => $actorId,
                'updated_by' => $actorId,
            ])->save();

            return $document->load(['items.product', 'items.batch']);
        }, 3);
    }
}
