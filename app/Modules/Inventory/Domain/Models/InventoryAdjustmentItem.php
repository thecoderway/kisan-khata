<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Builders\ImmutableInventoryBuilder;
use App\Modules\Inventory\Domain\Models\Concerns\AllowsInventoryModelLifecycleMutations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryAdjustmentItem extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    protected $fillable = [
        'inventory_adjustment_document_id', 'product_id', 'adjustment_type',
        'batch_mode', 'batch_id', 'batch_code', 'quantity', 'unit_cost',
        'manufacturing_date', 'expiry_date',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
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
        static::creating(function (self $item): void {
            $item->assertDraftDocument();
        });

        static::updating(function (self $item): void {
            $item->assertDraftDocument();
        });

        static::deleting(function (self $item): void {
            $item->assertDraftDocument();
        });
    }

    private function assertDraftDocument(): void
    {
        if ($this->document()->where('status', InventoryAdjustmentDocument::STATUS_POSTED)->exists()) {
            throw new LogicException('Items of a posted stock adjustment document are immutable.');
        }
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(InventoryAdjustmentDocument::class, 'inventory_adjustment_document_id');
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
