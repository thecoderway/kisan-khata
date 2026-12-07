<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\OpeningStockDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class OpeningStockPostingService
{
    public function __construct(
        private readonly StockMovementPostingService $movements,
    ) {}

    public function post(int $documentId, int $actorId): OpeningStockDocument
    {
        return DB::transaction(function () use ($documentId, $actorId): OpeningStockDocument {
            $document = OpeningStockDocument::query()
                ->whereKey($documentId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($document->status === OpeningStockDocument::STATUS_POSTED) {
                return $document->load('items');
            }

            if ($document->status !== OpeningStockDocument::STATUS_DRAFT) {
                throw new LogicException('Only draft opening stock documents can be posted.');
            }

            $items = $document->items()->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Opening Stock में कम-से-कम एक item होना आवश्यक है।',
                ]);
            }

            $productIds = $items->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw new LogicException('An opening stock item references a product outside the current shop.');
            }

            $shop = app(CurrentShop::class)->require();
            $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
            $effectiveAt = CarbonImmutable::parse($document->stock_date->toDateString(), $timezone)->startOfDay();

            foreach ($items as $item) {
                $product = $products->get((int) $item->product_id);

                if ($product === null || $product->is_active !== true) {
                    throw ValidationException::withMessages([
                        'items' => 'निष्क्रिय product का Opening Stock post नहीं किया जा सकता।',
                    ]);
                }

                $quantity = (string) $item->getRawOriginal('quantity');
                $unitCost = (string) $item->getRawOriginal('unit_cost');

                if (preg_match('/^(?:0|[1-9]\\d{0,14})(?:\\.\\d{1,3})?$/', $quantity) !== 1
                    || (float) $quantity <= 0
                    || preg_match('/^(?:0|[1-9]\\d{0,13})(?:\\.\\d{1,4})?$/', $unitCost) !== 1) {
                    throw ValidationException::withMessages([
                        'items' => 'Quantity या unit cost का format मान्य नहीं है।',
                    ]);
                }

                if ($product->expiry_applicable && $item->expiry_date === null) {
                    throw ValidationException::withMessages([
                        'items' => 'इस product के प्रत्येक batch की expiry date आवश्यक है।',
                    ]);
                }

                $batchCode = $item->batch_code === null ? null : trim($item->batch_code);
                $identityKey = $batchCode === null || $batchCode === ''
                    ? 'AUTO-OPN-'.$document->id.'-'.$item->id
                    : $batchCode;

                $existingBatch = ProductBatch::query()
                    ->where('product_id', $product->id)
                    ->where('identity_key', $identityKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingBatch !== null) {
                    throw ValidationException::withMessages([
                        'items' => 'इस product-batch के लिए Opening Stock पहले से दर्ज है या batch पहले से मौजूद है।',
                    ]);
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
                    'created_from_type' => 'opening_stock',
                    'created_from_id' => $document->id,
                    'created_from_line_id' => $item->id,
                    'created_by' => $actorId,
                ]);

                $item->forceFill(['batch_id' => $batch->id])->save();

                $idempotencyKey = hash('sha256', implode('|', [
                    'opening_stock.post',
                    $document->shop_id,
                    $document->id,
                    $item->id,
                ]));

                $this->movements->post(
                    (int) $product->id,
                    (int) $batch->id,
                    StockMovement::TYPE_OPENING_STOCK_IN,
                    $quantity,
                    $effectiveAt,
                    'opening_stock',
                    (int) $document->id,
                    (int) $item->id,
                    $actorId,
                    $idempotencyKey,
                    ['document_number' => $document->document_number],
                );
            }

            $document->forceFill([
                'status' => OpeningStockDocument::STATUS_POSTED,
                'posted_at' => now(),
                'posted_by' => $actorId,
                'updated_by' => $actorId,
            ])->save();

            return $document->load('items');
        }, 3);
    }
}
