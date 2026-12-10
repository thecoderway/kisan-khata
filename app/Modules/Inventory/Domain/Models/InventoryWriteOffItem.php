<?php

namespace App\\Modules\\Inventory\\Domain\\Models;

use App\\Models\\Concerns\\BelongsToCurrentShop;
use App\\Modules\\Inventory\\Domain\\Models\\Builders\\ImmutableInventoryBuilder;
use App\\Modules\\Inventory\\Domain\\Models\\Concerns\\AllowsInventoryModelLifecycleMutations;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use LogicException;

class InventoryWriteOffItem extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    protected $fillable = [
        'inventory_write_off_document_id', 'product_id', 'batch_id',
        'write_off_type', 'quantity', 'reason',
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
        if ($this->document()->where('status', InventoryWriteOffDocument::STATUS_POSTED)->exists()) {
            throw new LogicException('Items of a posted inventory write-off document are immutable.');
        }
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(InventoryWriteOffDocument::class, 'inventory_write_off_document_id');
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
