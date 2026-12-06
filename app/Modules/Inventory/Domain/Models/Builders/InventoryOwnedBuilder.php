<?php

namespace App\Modules\Inventory\Domain\Models\Builders;

use App\Models\Builders\TenantOwnedBuilder;
use LogicException;

/**
 * Inventory master rows must use audited lifecycle operations, never bulk delete.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends TenantOwnedBuilder<TModel>
 */
class InventoryOwnedBuilder extends TenantOwnedBuilder
{
    public function delete($id = null)
    {
        throw new LogicException('Inventory records cannot be bulk deleted; use the audited lifecycle operation.');
    }
}
