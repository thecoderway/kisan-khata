<?php

namespace App\\Models;

use App\\Models\\Concerns\\BelongsToCurrentShop;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
use LogicException;

class CustomerReturnSettlement extends Model
{
    use BelongsToCurrentShop;

    protected $table = 'customer_return_settlements';

    public $timestamps = false;

    protected $fillable = ['customer_id', 'customer_return_id', 'settlement_type', 'amount', 'created_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CustomerReturnSettlement records are immutable.'));
        static::deleting(fn () => throw new LogicException('CustomerReturnSettlement records cannot be deleted.'));
    }

    public function customerReturn(): BelongsTo { return $this->belongsTo(CustomerReturn::class, 'customer_return_id'); }
}
