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

class InventorySupplierReturnDocument extends Model
{
    use AllowsInventoryModelLifecycleMutations;
    use BelongsToCurrentShop;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'supplier_id', 'supplier_name_snapshot', 'document_number', 'return_date',
        'status', 'notes', 'posted_at', 'posted_by', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'immutable_date',
            'posted_at' => 'immutable_datetime',
        ];
    }

    public function newEloquentBuilder($query): ImmutableInventoryBuilder
    {
        return new ImmutableInventoryBuilder($query);
    }

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if ($document->getOriginal('status') === self::STATUS_POSTED) {
                throw new LogicException('Posted supplier return documents are immutable.');
            }
        });

        static::deleting(fn () => throw new LogicException('Supplier return documents are retained; use a compensating stock workflow.'));
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventorySupplierReturnItem::class, 'inventory_supplier_return_document_id')->orderBy('id');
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
