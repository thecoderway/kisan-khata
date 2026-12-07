<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Builders\InventoryOwnedBuilder;
use Illuminate\Database\Eloquent\Model;

class InventoryIdempotencyKey extends Model
{
    use BelongsToCurrentShop;

    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_FAILED = 'FAILED';

    public $timestamps = false;

    protected $fillable = [
        'operation_type', 'key_hash', 'request_hash', 'status',
        'resource_type', 'resource_id', 'response_code', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'resource_id' => 'integer',
            'response_code' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function newEloquentBuilder($query): InventoryOwnedBuilder
    {
        return new InventoryOwnedBuilder($query);
    }
}
