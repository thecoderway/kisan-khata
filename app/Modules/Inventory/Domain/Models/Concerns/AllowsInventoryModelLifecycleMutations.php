<?php

namespace App\Modules\Inventory\Domain\Models\Concerns;

use App\Modules\Inventory\Domain\Models\Builders\ImmutableInventoryBuilder;

trait AllowsInventoryModelLifecycleMutations
{
    protected function setKeysForSaveQuery($query)
    {
        if ($query instanceof ImmutableInventoryBuilder) {
            $query->allowModelLifecycleMutation(true);
        }

        return parent::setKeysForSaveQuery($query);
    }
}
