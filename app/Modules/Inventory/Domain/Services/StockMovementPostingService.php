<?php

namespace App\Modules\Inventory\Domain\Services;

use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class StockMovementPostingService
{
    private const MOVEMENT_DIRECTIONS = [
        StockMovement::TYPE_OPENING_STOCK_IN => 'in',
        StockMovement::TYPE_PURCHASE_IN => 'in',
        StockMovement::TYPE_CUSTOMER_RETURN_IN => 'in',
        StockMovement::TYPE_ADJUSTMENT_IN => 'in',
        StockMovement::TYPE_SALE_OUT => 'out',
        StockMovement::TYPE_SUPPLIER_RETURN_OUT => 'out',
        StockMovement::TYPE_ADJUSTMENT_OUT => 'out',
        StockMovement::TYPE_DAMAGE_OUT => 'out',
        StockMovement::TYPE_EXPIRY_OUT => 'out',
    ];

    public function post(
        int $productId,
        int $batchId,
        string $movementType,
        string $quantity,
        DateTimeInterface $effectiveAt,
        string $sourceType,
        int $sourceId,
        int $sourceLineId,
        int $actorId,
        ?string $idempotencyKey = null,
        ?array $metadata = null,
    ): StockMovement {
        $direction = self::MOVEMENT_DIRECTIONS[$movementType] ?? null;

        if ($direction === null) {
            throw new InvalidArgumentException('Unsupported stock movement type.');
        }

        $quantityUnits = $this->toMilliUnits($quantity);

        if ($quantityUnits <= 0) {
            throw new InvalidArgumentException('Stock movement quantity must be greater than zero.');
        }

        if ($sourceType === '' || $sourceId <= 0 || $sourceLineId <= 0 || $actorId <= 0) {
            throw new InvalidArgumentException('Stock movement source and actor references are required.');
        }

        if ($idempotencyKey !== null && ! preg_match('/^[a-f0-9]{64}$/', $idempotencyKey)) {
            throw new InvalidArgumentException('Stock movement idempotency keys must be 64-character lowercase SHA-256 hashes.');
        }

        return DB::transaction(function () use (
            $productId,
            $batchId,
            $movementType,
            $direction,
            $quantity,
            $quantityUnits,
            $effectiveAt,
            $sourceType,
            $sourceId,
            $sourceLineId,
            $actorId,
            $idempotencyKey,
            $metadata,
        ): StockMovement {
            Product::query()
                ->whereKey($productId)
                ->lockForUpdate()
                ->firstOrFail();

            $batch = ProductBatch::query()
                ->whereKey($batchId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($direction === 'out') {
                $currentUnits = $this->ledgerBalanceInMilliUnits($batch);

                if ($currentUnits < $quantityUnits) {
                    throw new LogicException('Insufficient non-negative batch stock for this movement.');
                }
            }

            $movement = StockMovement::query()->create([
                'product_id' => $productId,
                'batch_id' => $batchId,
                'movement_type' => $movementType,
                'direction' => $direction,
                'quantity' => $quantity,
                'effective_at' => $effectiveAt,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_line_id' => $sourceLineId,
                'idempotency_key' => $idempotencyKey,
                'actor_id' => $actorId,
                'metadata' => $metadata,
                'created_at' => now(),
            ]);

            $batch->synchronizeRemainingQtyFromLedger();

            return $movement;
        }, 3);
    }

    private function ledgerBalanceInMilliUnits(ProductBatch $batch): int
    {
        $balance = (string) DB::table('stock_movements')
            ->where('shop_id', $batch->shop_id)
            ->where('batch_id', $batch->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN quantity WHEN direction = 'out' THEN -quantity ELSE 0 END), 0) AS balance")
            ->value('balance');

        if (! preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $balance)) {
            throw new LogicException('The stock movement ledger contains an invalid or negative batch balance.');
        }

        return $this->toMilliUnits($balance);
    }

    private function toMilliUnits(string $quantity): int
    {
        if (! preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity)) {
            throw new InvalidArgumentException('Stock quantities must be non-negative and have at most three decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $quantity, 2), 2, '');
        $units = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');

        return $units;
    }
}
