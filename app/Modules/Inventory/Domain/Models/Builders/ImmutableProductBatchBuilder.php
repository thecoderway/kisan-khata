<?php

namespace App\\Modules\\Inventory\\Domain\\Models\\Builders;

use LogicException;

/**
 * Batch balances are projections of the append-only stock movement ledger.
 *
 * @template TModel of \\Illuminate\\Database\\Eloquent\\Model
 *
 * @extends ImmutableInventoryBuilder<TModel>
 */
class ImmutableProductBatchBuilder extends ImmutableInventoryBuilder
{
    public function update(array $values)
    {
        if ($this->modelLifecycleMutation) {
            return parent::update($values);
        }

        throw new LogicException('Product batches must be changed through model lifecycle operations.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Product batch balances must be updated from the stock movement ledger.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Product batch balances must be updated from the stock movement ledger.');
    }
}
