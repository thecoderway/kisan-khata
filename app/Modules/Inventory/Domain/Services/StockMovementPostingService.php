<?php

namespace App\\Modules\\Inventory\\Domain\\Services;

use App\\Modules\\Inventory\\Domain\\Models\\InventoryIdempotencyKey;
use App\\Modules\\Inventory\\Domain\\Models\\Product;
use App\\Modules\\Inventory\\Domain\\Models\\ProductBatch;
use App\\Modules\\Inventory\\Domain\\Models\\StockMovement;
use App\\Tenancy\\CurrentShop;
use Brick\\Math\\BigDecimal;
use Brick\\Math\\BigInteger;
use DateTimeInterface;
use Illuminate\\Support\\Facades\\DB;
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

    private const IDEMPOTENCY_OPERATION = 'stock_movement.post';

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

        if ($quantityUnits->isLessThanOrEqualTo(BigInteger::zero())) {
            throw new InvalidArgumentException('Stock movement quantity must be greater than zero.');
        }

        if ($sourceType === '' || $sourceId <= 0 || $sourceLineId <= 0 || $actorId <= 0) {
            throw new InvalidArgumentException('Stock movement source and actor references are required.');
        }

        if ($idempotencyKey !== null && ! preg_match('/^[a-f0-9]{64}$/', $idempotencyKey)) {
            throw new InvalidArgumentException('Stock movement idempotency keys must be 64-character lowercase SHA-256 hashes.');
        }

        $requestHash = $idempotencyKey === null ? null : $this->requestHash(
            $productId,
            $batchId,
            $movementType,
            $quantity,
            $effectiveAt,
            $sourceType,
            $sourceId,
            $sourceLineId,
            $actorId,
            $metadata,
        );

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
            $requestHash,
            $metadata,
        ): StockMovement {
            $idempotencyRecord = $idempotencyKey === null
                ? null
                : $this->reserveIdempotencyKey($idempotencyKey, $requestHash);

            if ($idempotencyRecord?->status === InventoryIdempotencyKey::STATUS_COMPLETED) {
                if ($idempotencyRecord->resource_type !== StockMovement::class || $idempotencyRecord->resource_id === null) {
                    throw new LogicException('The completed inventory idempotency record has an invalid resource reference.');
                }

                return StockMovement::query()->findOrFail($idempotencyRecord->resource_id);
            }

            if ($idempotencyRecord !== null && $idempotencyRecord->status !== InventoryIdempotencyKey::STATUS_IN_PROGRESS) {
                throw new LogicException('The inventory idempotency key cannot be reused in its current state.');
            }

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

                if ($currentUnits->isLessThan($quantityUnits)) {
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

            if ($idempotencyRecord !== null) {
                $idempotencyRecord->forceFill([
                    'status' => InventoryIdempotencyKey::STATUS_COMPLETED,
                    'resource_type' => StockMovement::class,
                    'resource_id' => $movement->id,
                    'response_code' => 201,
                    'updated_at' => now(),
                ])->save();
            }

            return $movement;
        }, 3);
    }

    private function reserveIdempotencyKey(string $keyHash, string $requestHash): InventoryIdempotencyKey
    {
        $shopId = app(CurrentShop::class)->id();

        if ($shopId === null) {
            throw new LogicException('A current shop context is required for inventory idempotency.');
        }

        $now = now();

        DB::table('inventory_idempotency_keys')->insertOrIgnore([
            'shop_id' => $shopId,
            'operation_type' => self::IDEMPOTENCY_OPERATION,
            'key_hash' => $keyHash,
            'request_hash' => $requestHash,
            'status' => InventoryIdempotencyKey::STATUS_IN_PROGRESS,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $record = InventoryIdempotencyKey::query()
            ->where('operation_type', self::IDEMPOTENCY_OPERATION)
            ->where('key_hash', $keyHash)
            ->lockForUpdate()
            ->firstOrFail();

        if (! hash_equals($record->request_hash, $requestHash)) {
            throw new LogicException('Idempotency key was already used for a different stock movement request.');
        }

        return $record;
    }

    private function requestHash(
        int $productId,
        int $batchId,
        string $movementType,
        string $quantity,
        DateTimeInterface $effectiveAt,
        string $sourceType,
        int $sourceId,
        int $sourceLineId,
        int $actorId,
        ?array $metadata,
    ): string {
        $payload = [
            'product_id' => $productId,
            'batch_id' => $batchId,
            'movement_type' => $movementType,
            'quantity' => BigDecimal::of($quantity)->toScale(3)->toString(),
            'effective_at' => $effectiveAt->format('Y-m-d\\TH:i:s.uP'),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_line_id' => $sourceLineId,
            'actor_id' => $actorId,
            'metadata' => $this->normalizeMetadata($metadata),
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function normalizeMetadata(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalizeMetadata($item), $value);
        }

        ksort($value, SORT_STRING);

        foreach ($value as $key => $item) {
            $value[$key] = $this->normalizeMetadata($item);
        }

        return $value;
    }

    private function ledgerBalanceInMilliUnits(ProductBatch $batch): BigInteger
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

    private function toMilliUnits(string $quantity): BigInteger
    {
        if (! preg_match('/^(?:0|[1-9]\d{0,14})(?:\.\d{1,3})?$/', $quantity)) {
            throw new InvalidArgumentException('Stock quantities must be non-negative and have at most three decimal places.');
        }

        return BigDecimal::of($quantity)->multipliedBy(1000)->toBigIntegerExact();
    }
}
