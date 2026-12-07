<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Builders\ImmutableProductBatchBuilder;
use App\Modules\Inventory\Domain\Models\Concerns\AllowsInventoryModelLifecycleMutations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

class ProductBatch extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    private bool $ledgerBalanceMutation = false;

    protected $fillable = [
        'product_id', 'batch_code', 'identity_key', 'received_at',
        'manufacturing_date', 'expiry_date', 'unit_cost',
        'created_from_type', 'created_from_id', 'created_from_line_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'immutable_datetime',
            'manufacturing_date' => 'immutable_date',
            'expiry_date' => 'immutable_date',
            'unit_cost' => 'decimal:4',
            'remaining_qty' => 'decimal:3',
        ];
    }

    public function newEloquentBuilder($query): ImmutableProductBatchBuilder
    {
        return new ImmutableProductBatchBuilder($query);
    }

    protected function performInsert(Builder $query)
    {
        if ($query instanceof ImmutableProductBatchBuilder) {
            $query->allowModelLifecycleInsert(true);
        }

        try {
            return parent::performInsert($query);
        } finally {
            if ($query instanceof ImmutableProductBatchBuilder) {
                $query->allowModelLifecycleInsert(false);
            }
        }
    }

    protected static function booted(): void
    {
        static::creating(function (ProductBatch $batch): void {
            if ((float) $batch->getAttribute('remaining_qty') !== 0.0) {
                throw new LogicException('New product batches must start with zero stock; post a stock movement instead.');
            }

            $batch->setAttribute('remaining_qty', '0.000');
        });

        static::updating(function (ProductBatch $batch): void {
            if ($batch->isDirty('remaining_qty') && ! $batch->ledgerBalanceMutation) {
                throw new LogicException('Product batch balances can only be synchronized from the stock movement ledger.');
            }
        });
    }

    /**
     * Synchronize the cached balance after the corresponding immutable movement
     * has been written in the same database transaction.
     */
    public function synchronizeRemainingQtyFromLedger(): void
    {
        if (! $this->exists || DB::transactionLevel() < 1) {
            throw new LogicException('Stock balance synchronization requires a persisted batch inside a database transaction.');
        }

        $shopId = (int) $this->shop_id;
        $batchId = (int) $this->getKey();

        $lockedBatch = DB::table('product_batches')
            ->where('shop_id', $shopId)
            ->where('id', $batchId)
            ->lockForUpdate()
            ->first();

        if (! $lockedBatch) {
            throw new LogicException('The product batch no longer exists in the current shop.');
        }

        $quantity = (string) DB::table('stock_movements')
            ->where('shop_id', $shopId)
            ->where('batch_id', $batchId)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN quantity WHEN direction = 'out' THEN -quantity ELSE 0 END), 0) AS balance")
            ->value('balance');

        if (! preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity)) {
            throw new LogicException('The stock movement ledger produced an invalid or negative batch balance.');
        }

        $this->ledgerBalanceMutation = true;

        try {
            $this->setAttribute('remaining_qty', $quantity);
            $this->save();
        } finally {
            $this->ledgerBalanceMutation = false;
        }
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'batch_id')->orderBy('effective_at')->orderBy('id');
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class, 'batch_id');
    }

    public function openingStockItems(): HasMany
    {
        return $this->hasMany(OpeningStockItem::class, 'batch_id');
    }
}
