<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\InventorySupplierReturnDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\PurchaseItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventorySupplierReturnPostingService
{
    public function __construct(private readonly StockMovementPostingService $movements) {}

    public function post(int $documentId, int $actorId): InventorySupplierReturnDocument
    {
        return DB::transaction(function () use ($documentId, $actorId): InventorySupplierReturnDocument {
            $document = InventorySupplierReturnDocument::query()->whereKey($documentId)->lockForUpdate()->firstOrFail();

            if ($document->status === InventorySupplierReturnDocument::STATUS_POSTED) {
                return $document->load(['items.product', 'items.batch', 'items.purchase', 'supplier']);
            }
            if ($document->status !== InventorySupplierReturnDocument::STATUS_DRAFT) {
                throw new LogicException('Only draft supplier returns can be posted.');
            }

            $items = $document->items()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Supplier Return में कम-से-कम एक आइटम आवश्यक है।']);
            }

            $supplier = DB::table('suppliers')->where('shop_id', $document->shop_id)
                ->where('id', $document->supplier_id)->lockForUpdate()->first();
            if (! $supplier) {
                throw new LogicException('Supplier reference is outside the current shop.');
            }

            $purchaseIds = $items->pluck('purchase_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $purchases = Purchase::query()->whereIn('id', $purchaseIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $purchaseItemIds = $items->pluck('purchase_item_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $purchaseItems = PurchaseItem::query()->whereIn('id', $purchaseItemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $batchIds = $items->pluck('batch_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $batches = ProductBatch::query()->whereIn('id', $batchIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $productIds = $items->pluck('product_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $products = Product::query()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($items as $item) {
                $purchase = $purchases->get((int) $item->purchase_id);
                $purchaseItem = $purchaseItems->get((int) $item->purchase_item_id);
                $batch = $batches->get((int) $item->batch_id);
                $product = $products->get((int) $item->product_id);

                if (! $purchase || $purchase->status !== Purchase::STATUS_POSTED
                    || (int) $purchase->supplier_id !== (int) $document->supplier_id
                    || ! $purchaseItem || (int) $purchaseItem->purchase_id !== (int) $purchase->id
                    || (int) $purchaseItem->product_id !== (int) $item->product_id
                    || (int) $purchaseItem->batch_id !== (int) $batch?->id
                    || ! $batch || (int) $batch->product_id !== (int) $item->product_id
                    || $batch->created_from_type !== 'purchase'
                    || (int) $batch->created_from_id !== (int) $purchase->id
                    || (int) $batch->created_from_line_id !== (int) $purchaseItem->id
                    || ! $product || ! $product->is_active) {
                    throw ValidationException::withMessages(['items' => 'केवल इसी Supplier की posted Purchase से प्राप्त बैच लौटाए जा सकते हैं।']);
                }

                $alreadyReturned = (string) DB::table('inventory_supplier_return_items as sri')
                    ->join('inventory_supplier_return_documents as srd', function ($join): void {
                        $join->on('srd.id', '=', 'sri.inventory_supplier_return_document_id')
                            ->on('srd.shop_id', '=', 'sri.shop_id');
                    })
                    ->where('sri.shop_id', $document->shop_id)
                    ->where('sri.purchase_item_id', $purchaseItem->id)
                    ->where('srd.status', InventorySupplierReturnDocument::STATUS_POSTED)
                    ->sum('sri.quantity');

                $requested = (string) $item->getRawOriginal('quantity');
                $remaining = BigDecimal::of((string) $purchaseItem->getRawOriginal('quantity'))
                    ->minus(BigDecimal::of($alreadyReturned));
                if (BigDecimal::of($requested)->isGreaterThan($remaining)) {
                    throw ValidationException::withMessages(['items' => 'इस Purchase line की शेष लौटाने योग्य मात्रा से अधिक मात्रा दर्ज है।']);
                }

                $effectiveAt = CarbonImmutable::parse(
                    $document->return_date->toDateString(),
                    app(CurrentShop::class)->require()->timezone ?: config('app.timezone', 'UTC'),
                )->startOfDay();
                $key = hash('sha256', implode('|', ['supplier_return.post', $document->shop_id, $document->id, $item->id]));

                try {
                    $this->movements->post(
                        (int) $product->id,
                        (int) $batch->id,
                        StockMovement::TYPE_SUPPLIER_RETURN_OUT,
                        $requested,
                        $effectiveAt,
                        'inventory_supplier_return',
                        (int) $document->id,
                        (int) $item->id,
                        $actorId,
                        $key,
                        ['document_number' => $document->document_number, 'purchase_id' => $purchase->id, 'purchase_item_id' => $purchaseItem->id, 'reason' => $item->reason],
                    );
                } catch (LogicException $exception) {
                    if (! str_contains($exception->getMessage(), 'Insufficient non-negative batch stock')) {
                        throw $exception;
                    }
                    throw ValidationException::withMessages(['items' => 'चुने गए बैच में लौटाने के लिए पर्याप्त उपलब्ध स्टॉक नहीं है।']);
                }
            }

            $document->forceFill([
                'status' => InventorySupplierReturnDocument::STATUS_POSTED,
                'posted_at' => now(),
                'posted_by' => $actorId,
                'updated_by' => $actorId,
            ])->save();

            return $document->load(['items.product', 'items.batch', 'items.purchase', 'supplier']);
        }, 3);
    }
}
