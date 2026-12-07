<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Builders\ImmutableStockMovementBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockMovement extends Model
{
    use BelongsToCurrentShop;

    public const TYPE_OPENING_STOCK_IN = 'opening_stock_in';

    public const TYPE_PURCHASE_IN = 'purchase_in';

    public const TYPE_SALE_OUT = 'sale_out';

    public const TYPE_CUSTOMER_RETURN_IN = 'customer_return_in';

    public const TYPE_SUPPLIER_RETURN_OUT = 'supplier_return_out';

    public const TYPE_ADJUSTMENT_IN = 'adjustment_in';

    public const TYPE_ADJUSTMENT_OUT = 'adjustment_out';

    public const TYPE_DAMAGE_OUT = 'damage_out';

    public const TYPE_EXPIRY_OUT = 'expiry_out';

    public $timestamps = false;

    protected $fillable = [
        'product_id', 'batch_id', 'movement_type', 'direction', 'quantity',
        'effective_at', 'source_type', 'source_id', 'source_line_id',
        'idempotency_key', 'actor_id', 'metadata', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'effective_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    public function newEloquentBuilder($query): ImmutableStockMovementBuilder
    {
        return new ImmutableStockMovementBuilder($query);
    }

    protected function performInsert(Builder $query)
    {
        if ($query instanceof ImmutableStockMovementBuilder) {
            $query->allowModelLifecycleInsert(true);
        }

        try {
            return parent::performInsert($query);
        } finally {
            if ($query instanceof ImmutableStockMovementBuilder) {
                $query->allowModelLifecycleInsert(false);
            }
        }
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements are immutable.'));
        static::deleting(fn () => throw new LogicException('Stock movements are immutable.'));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
