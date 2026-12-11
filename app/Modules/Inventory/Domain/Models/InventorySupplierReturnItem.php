<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Builders\ImmutableInventoryBuilder;
use App\Modules\Inventory\Domain\Models\Concerns\AllowsInventoryModelLifecycleMutations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventorySupplierReturnItem extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    protected $fillable = [
        'inventory_supplier_return_document_id', 'purchase_id', 'purchase_item_id',
        'product_id', 'batch_id', 'quantity', 'reason',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function newEloquentBuilder($query): ImmutableInventoryBuilder
    {
        return new ImmutableInventoryBuilder($query);
    }

    protected static function booted(): void
    {
        static::creating(fn (self $item) => $item->assertDraftDocument());
        static::updating(fn (self $item) => $item->assertDraftDocument());
        static::deleting(fn (self $item) => $item->assertDraftDocument());
    }

    private function assertDraftDocument(): void
    {
        if ($this->document()->where('status', InventorySupplierReturnDocument::STATUS_POSTED)->exists()) {
            throw new LogicException('Items of a posted supplier return are immutable.');
        }
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(InventorySupplierReturnDocument::class, 'inventory_supplier_return_document_id');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }
}
