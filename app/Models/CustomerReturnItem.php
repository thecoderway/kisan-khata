<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CustomerReturnItem extends Model
{
    use BelongsToCurrentShop;

    public $timestamps = false;

    protected $fillable = [
        'customer_id',
        'sale_id',
        'customer_return_id',
        'sale_item_id',
        'quantity',
        'product_name',
        'unit_name',
        'unit_price',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CustomerReturnItem records are immutable.'));
        static::deleting(fn () => throw new LogicException('CustomerReturnItem records cannot be deleted.'));
    }

    public function customerReturn(): BelongsTo
    {
        return $this->belongsTo(CustomerReturn::class, 'customer_return_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function dispositions(): HasMany
    {
        return $this->hasMany(CustomerReturnItemDisposition::class, 'customer_return_item_id');
    }
}
