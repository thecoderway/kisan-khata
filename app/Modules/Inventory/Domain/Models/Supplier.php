<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Builders\InventoryOwnedBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToCurrentShop;

    protected $fillable = ['name', 'is_active', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function newEloquentBuilder($query): InventoryOwnedBuilder
    {
        return new InventoryOwnedBuilder($query);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}
