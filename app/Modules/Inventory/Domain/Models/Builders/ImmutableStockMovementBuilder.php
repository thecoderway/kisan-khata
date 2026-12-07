<?php

namespace App\Modules\Inventory\Domain\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Stock movements are append-only; all mutation paths are disabled.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends InventoryOwnedBuilder<TModel>
 */
class ImmutableStockMovementBuilder extends InventoryOwnedBuilder
{
    public function update(array $values)
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function delete($id = null)
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Stock movements are append-only; upsert is not allowed.');
    }

    public function truncate()
    {
        throw new LogicException('Stock movements are immutable.');
    }
}
