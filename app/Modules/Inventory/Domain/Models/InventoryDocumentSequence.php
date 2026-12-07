<?php

namespace App\Modules\Inventory\Domain\Models;

use App\Models\Concerns\BelongsToCurrentShop;
use App\Modules\Inventory\Domain\Models\Builders\InventoryOwnedBuilder;
use Illuminate\Database\Eloquent\Model;

class InventoryDocumentSequence extends Model
{
    use BelongsToCurrentShop;

    protected $fillable = ['document_type', 'document_year', 'next_number'];

    protected function casts(): array
    {
        return ['document_year' => 'integer', 'next_number' => 'integer'];
    }

    public function newEloquentBuilder($query): InventoryOwnedBuilder
    {
        return new InventoryOwnedBuilder($query);
    }
}
