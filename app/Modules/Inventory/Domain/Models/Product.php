<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Builders\InventoryOwnedBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Product extends Model
{
    use BelongsToCurrentShop;

    public function newEloquentBuilder($query): InventoryOwnedBuilder
    {
        return new InventoryOwnedBuilder($query);
    }

    protected $fillable = [
        'category_id', 'unit_id', 'product_code', 'name', 'selling_price',
        'minimum_stock_qty', 'expiry_applicable', 'expiry_alert_days',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'minimum_stock_qty' => 'integer',
            'expiry_applicable' => 'boolean',
            'expiry_alert_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Products are deactivated, not deleted.'));
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<ProductBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class)->whereNull('removed_at');
    }

    /** @return HasMany<ProductBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class)->orderBy('received_at')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
