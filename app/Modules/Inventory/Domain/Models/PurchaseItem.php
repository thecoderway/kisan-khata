<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Builders\ImmutableInventoryBuilder;
use App\Modules\Inventory\Domain\Models\Concerns\AllowsInventoryModelLifecycleMutations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PurchaseItem extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    protected $fillable = [
        'purchase_id', 'product_id', 'batch_id', 'batch_code',
        'quantity', 'unit_cost', 'taxable_amount', 'cgst_rate', 'cgst_amount', 'sgst_rate', 'sgst_amount', 'igst_rate', 'igst_amount', 'manufacturing_date', 'expiry_date',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'taxable_amount' => 'decimal:2',
            'cgst_rate' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_rate' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_rate' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'manufacturing_date' => 'immutable_date',
            'expiry_date' => 'immutable_date',
        ];
    }

    public function newEloquentBuilder($query): ImmutableInventoryBuilder
    {
        return new ImmutableInventoryBuilder($query);
    }

    protected static function booted(): void
    {
        static::creating(function (PurchaseItem $item): void {
            if ($item->purchase()->where('status', Purchase::STATUS_POSTED)->exists()) {
                throw new LogicException('Items cannot be added to a posted purchase.');
            }
        });

        static::updating(function (PurchaseItem $item): void {
            if ($item->purchase()->where('status', Purchase::STATUS_POSTED)->exists()) {
                throw new LogicException('Items of a posted purchase are immutable.');
            }
        });

        static::deleting(function (PurchaseItem $item): void {
            if ($item->purchase()->where('status', Purchase::STATUS_POSTED)->exists()) {
                throw new LogicException('Items of a posted purchase are immutable.');
            }
        });
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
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
