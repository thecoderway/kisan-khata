<?php

namespace App\Modules\Inventory\Domain\Exceptions;

use LogicException;

class InsufficientStockException extends LogicException
{
    public function __construct(
        public readonly int $productId,
        public readonly string $requestedQuantity,
        public readonly string $availableQuantity,
    ) {
        parent::__construct('Insufficient non-expired stock is available for this product.');
    }
}
