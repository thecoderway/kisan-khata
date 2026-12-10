<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CustomerReturnItemDisposition extends Model
{
    use BelongsToCurrentShop;

    public $timestamps = false;

    protected $fillable = [
        'customer_return_item_id',
        'product_id',
        'batch_id',
        'disposition',
        'quantity',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CustomerReturnItemDisposition records are immutable.'));
        static::deleting(fn () => throw new LogicException('CustomerReturnItemDisposition records cannot be deleted.'));
    }

    public function returnItem(): BelongsTo
    {
        return $this->belongsTo(CustomerReturnItem::class, 'customer_return_item_id');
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
