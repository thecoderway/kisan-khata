<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CustomerReturn extends Model
{
    use BelongsToCurrentShop;

    public $timestamps = false;

    protected $fillable = [
        'customer_id',
        'sale_id',
        'return_number',
        'return_date',
        'return_amount',
        'cash_refund_amount',
        'credit_adjustment_amount',
        'status',
        'reason',
        'financial_transaction_id',
        'idempotency_key_id',
        'created_by',
        'posted_by',
        'posted_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'return_amount' => 'decimal:2',
            'cash_refund_amount' => 'decimal:2',
            'credit_adjustment_amount' => 'decimal:2',
            'posted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CustomerReturn records are immutable.'));
        static::deleting(fn () => throw new LogicException('CustomerReturn records cannot be deleted.'));
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerReturnItem::class, 'customer_return_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(CustomerReturnSettlement::class, 'customer_return_id');
    }

    public function refundAllocations(): HasMany
    {
        return $this->hasMany(CustomerReturnRefundAllocation::class, 'customer_return_id');
    }
}
