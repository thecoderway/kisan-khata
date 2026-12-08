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

    /**
     * Allow an individual model deletion to pass through the immutable builder.
     * Bulk deletes remain blocked; model deleting events still enforce draft-only
     * document-line lifecycle rules before this method is reached.
     */
    protected function performDeleteOnModel()
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());

        try {
            $query->delete();
            $this->exists = false;
        } finally {
            if ($query instanceof ImmutableInventoryBuilder) {
                $query->allowModelLifecycleMutation(false);
            }
        }
    }
}
