<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Builders\InventoryOwnedBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventorySetting extends Model
{
    use BelongsToCurrentShop;

    protected $fillable = ['default_expiry_alert_days', 'default_itc_eligible', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['default_expiry_alert_days' => 'integer', 'default_itc_eligible' => 'boolean'];
    }

    public function newEloquentBuilder($query): InventoryOwnedBuilder
    {
        return new InventoryOwnedBuilder($query);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
