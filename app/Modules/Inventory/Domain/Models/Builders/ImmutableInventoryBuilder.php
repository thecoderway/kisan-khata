<?php

namespace App\Modules\Inventory\Domain\Models\Builders;

use LogicException;

/**
 * Prevents set-based mutations that bypass document lifecycle model events.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends InventoryOwnedBuilder<TModel>
 */
class ImmutableInventoryBuilder extends InventoryOwnedBuilder
{
    private bool $modelLifecycleMutation = false;

    public function allowModelLifecycleMutation(bool $allow): void
    {
        $this->modelLifecycleMutation = $allow;
    }

    public function update(array $values)
    {
        if ($this->modelLifecycleMutation) {
            return parent::update($values);
        }

        throw new LogicException('Inventory documents and lines must be changed through model lifecycle operations.');
    }

    public function delete($id = null)
    {
        if ($this->modelLifecycleMutation) {
            return parent::delete($id);
        }

        throw new LogicException('Inventory documents and lines cannot be bulk deleted.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Inventory documents and lines cannot be bulk upserted.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Inventory documents and lines cannot be bulk incremented.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Inventory documents and lines cannot be bulk decremented.');
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('Inventory documents and lines cannot be bulk incremented.');
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw new LogicException('Inventory documents and lines cannot be bulk decremented.');
    }

    public function insert(array $values)
    {
        throw new LogicException('Inventory documents and lines must be created through model lifecycle operations.');
    }

    public function insertOrIgnore(array $values)
    {
        throw new LogicException('Inventory documents and lines must be created through model lifecycle operations.');
    }

    public function insertUsing(array $columns, $query)
    {
        throw new LogicException('Bulk inventory document inserts are not allowed.');
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        throw new LogicException('Bulk inventory document inserts are not allowed.');
    }

    public function insertOrIgnoreReturning(array $values, array $returning = ['*'], array|string|null $uniqueBy = null)
    {
        throw new LogicException('Bulk inventory document inserts are not allowed.');
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        throw new LogicException('Inventory documents and lines must be created through model lifecycle operations.');
    }

    public function truncate()
    {
        throw new LogicException('Inventory documents and lines cannot be truncated.');
    }
}
