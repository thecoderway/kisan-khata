<?php

namespace App\\Models;

use App\\Models\\Concerns\\BelongsToCurrentShop;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
use LogicException;

class CustomerReturnItemDisposition extends Model
{
    use BelongsToCurrentShop;

    protected $table = 'customer_return_item_dispositions';

    public $timestamps = false;

    protected $fillable = ['customer_return_item_id', 'product_id', 'batch_id', 'disposition', 'quantity', 'created_at'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CustomerReturnItemDisposition records are immutable.'));
        static::deleting(fn () => throw new LogicException('CustomerReturnItemDisposition records cannot be deleted.'));
    }

    public function returnItem(): BelongsTo { return $this->belongsTo(CustomerReturnItem::class, 'customer_return_item_id'); }

    public function product(): BelongsTo { return $this->belongsTo(\\App\\Modules\\Inventory\\Domain\\Models\\Product::class); }

    public function batch(): BelongsTo { return $this->belongsTo(\\App\\Modules\\Inventory\\Domain\\Models\\ProductBatch::class, 'batch_id'); }
}
