<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Builders\ImmutableInventoryBuilder;
use App\Modules\Inventory\Domain\Models\Concerns\AllowsInventoryModelLifecycleMutations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Purchase extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'supplier_id', 'document_number', 'purchase_date', 'status',
        'notes', 'itc_eligible', 'itc_eligible_snapshot', 'taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'invoice_total', 'invoice_total_manual', 'posted_at', 'posted_by', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'immutable_date',
            'posted_at' => 'immutable_datetime',
            'itc_eligible' => 'boolean',
            'itc_eligible_snapshot' => 'boolean',
            'taxable_total' => 'decimal:2',
            'cgst_total' => 'decimal:2',
            'sgst_total' => 'decimal:2',
            'igst_total' => 'decimal:2',
            'invoice_total' => 'decimal:2',
            'invoice_total_manual' => 'boolean',
        ];
    }

    public function newEloquentBuilder($query): ImmutableInventoryBuilder
    {
        return new ImmutableInventoryBuilder($query);
    }

    protected static function booted(): void
    {
        static::updating(function (Purchase $purchase): void {
            if ($purchase->getOriginal('status') === self::STATUS_POSTED) {
                throw new LogicException('Posted purchases are immutable.');
            }
        });

        static::deleting(fn () => throw new LogicException('Purchase documents are retained; use a compensating stock workflow.'));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
