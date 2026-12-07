<?php

namespace App\Modules\Inventory\Domain\Models\Builders;

use LogicException;

/**
 * Product batch mutations must pass through model lifecycle guards.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends ImmutableInventoryBuilder<TModel>
 */
class ImmutableProductBatchBuilder extends ImmutableInventoryBuilder
{
    private bool $modelLifecycleInsert = false;

    public function allowModelLifecycleInsert(bool $allow): void
    {
        $this->modelLifecycleInsert = $allow;
    }

    public function insertGetId(array $values, $sequence = null)
    {
        if (! $this->modelLifecycleInsert) {
            throw new LogicException('Product batches must be created through model lifecycle operations.');
        }

        return parent::insertGetId($values, $sequence);
    }
}
