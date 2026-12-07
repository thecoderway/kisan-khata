<?php

namespace App\Modules\Inventory\Domain\Models\Builders;

use LogicException;

/**
 * Stock movements are append-only; set-based mutation paths are disabled.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends InventoryOwnedBuilder<TModel>
 */
class ImmutableStockMovementBuilder extends InventoryOwnedBuilder
{
    private bool $modelLifecycleInsert = false;

    public function allowModelLifecycleInsert(bool $allow): void
    {
        $this->modelLifecycleInsert = $allow;
    }

    public function insertGetId(array $values, $sequence = null)
    {
        if (! $this->modelLifecycleInsert) {
            throw new LogicException('Stock movements must be created through model lifecycle operations.');
        }

        return parent::insertGetId($values, $sequence);
    }

    public function update(array $values)
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function delete($id = null)
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function insert(array $values)
    {
        throw new LogicException('Stock movements must be created through model lifecycle operations.');
    }

    public function insertOrIgnore(array $values)
    {
        throw new LogicException('Stock movements must be created through model lifecycle operations.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('Stock movements are immutable.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Stock movements are append-only; upsert is not allowed.');
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        throw new LogicException('Stock movements are append-only; updateOrInsert is not allowed.');
    }

    public function insertUsing(array $columns, $query)
    {
        throw new LogicException('Stock movements must be created through model lifecycle operations.');
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw new LogicException('Stock movements must be created through model lifecycle operations.');
    }

    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        throw new LogicException('Stock movements must be created through model lifecycle operations.');
    }

    public function truncate()
    {
        throw new LogicException('Stock movements are immutable.');
    }
}
