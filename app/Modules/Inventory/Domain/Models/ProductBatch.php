<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Builders\InventoryOwnedBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductBatch extends Model
{
    use BelongsToCurrentShop;

    protected $fillable = [
        'product_id', 'batch_code', 'identity_key', 'received_at',
        'manufacturing_date', 'expiry_date', 'unit_cost', 'remaining_qty',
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

    public function newEloquentBuilder($query): InventoryOwnedBuilder
    {
        return new InventoryOwnedBuilder($query);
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
