<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CustomerReturnRefundAllocation extends Model
{
    use BelongsToCurrentShop;

    public $timestamps = false;

    protected $fillable = [
        'customer_id',
        'sale_id',
        'customer_return_id',
        'payment_id',
        'payment_allocation_item_id',
        'amount',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CustomerReturnRefundAllocation records are immutable.'));
        static::deleting(fn () => throw new LogicException('CustomerReturnRefundAllocation records cannot be deleted.'));
    }

    public function customerReturn(): BelongsTo
    {
        return $this->belongsTo(CustomerReturn::class, 'customer_return_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function allocationItem(): BelongsTo
    {
        return $this->belongsTo(PaymentAllocationItem::class, 'payment_allocation_item_id');
    }
}
