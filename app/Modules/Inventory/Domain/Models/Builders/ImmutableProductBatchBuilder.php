<?php

namespace App\\Modules\\Inventory\\Domain\\Models\\Builders;

/**
 * Product batch mutations must pass through model lifecycle guards.
 *
 * @template TModel of \\Illuminate\\Database\\Eloquent\\Model
 *
 * @extends ImmutableInventoryBuilder<TModel>
 */
class ImmutableProductBatchBuilder extends ImmutableInventoryBuilder
{
}
