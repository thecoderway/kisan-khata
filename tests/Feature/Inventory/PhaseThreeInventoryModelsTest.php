<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\OpeningStockDocument;
use App\Modules\Inventory\Domain\Models\OpeningStockItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\PurchaseItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\Supplier;
use App\Modules\Inventory\Domain\Services\BatchAvailabilityService;
use App\Modules\Inventory\Domain\Services\InventoryAlertQueryService;
use App\Modules\Inventory\Domain\Services\InventoryDocumentNumberService;
use App\Modules\Inventory\Domain\Services\OpeningStockPostingService;
use App\Modules\Inventory\Domain\Services\PurchasePostingService;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class PhaseThreeInventoryModelsTest extends TestCase
{
    use RefreshDatabase;

    private function shopContext(): array
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        app(CurrentShop::class)->set($shop);

        $unitId = (int) DB::table('units')
            ->where('shop_id', $shop->id)
            ->where('unit_code', 'kg')
            ->value('id');

        $product = Product::query()->create([
            'name' => 'यूरिया',
            'unit_id' => $unitId,
            'selling_price' => '275.50',
            'expiry_applicable' => false,
        ]);

        return [$shop, $user, $product];
    }

    private function receiveBatch(Product $product, User $user, string $code, string $quantity, ?string $expiryDate, int $lineId, ?string $receivedAt = null): ProductBatch
    {
        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => $code,
            'identity_key' => $code,
            'received_at' => $receivedAt ?? now(),
            'expiry_date' => $expiryDate,
            'unit_cost' => '10.0000',
            'created_from_type' => 'purchase',
            'created_from_id' => $lineId,
            'created_from_line_id' => $lineId,
            'created_by' => $user->id,
        ]);

        app(StockMovementPostingService::class)->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            $quantity,
            now(),
            'purchase',
            $lineId,
            $lineId,
            $user->id,
        );

        return $batch->fresh();
    }

    public function test_inventory_models_are_scoped_to_the_current_shop(): void
    {
        [$shopA, , $productA] = $this->shopContext();
        $shopB = Shop::factory()->create();
        $unitB = (int) DB::table('units')->where('shop_id', $shopB->id)->where('unit_code', 'kg')->value('id');

        app(CurrentShop::class)->set($shopB);

        $productB = Product::query()->create([
            'name' => 'डीएपी',
            'unit_id' => $unitB,
            'selling_price' => '1200.00',
        ]);

        $this->assertSame([$productB->id], Product::query()->pluck('id')->all());
        $this->assertNotContains($productA->id, Product::query()->pluck('id')->all());

        app(CurrentShop::class)->set($shopA);
        $this->assertSame([$productA->id], Product::query()->pluck('id')->all());
    }

    public function test_batch_purchase_and_supplier_relationships_are_available(): void
    {
        [$shop, $user, $product] = $this->shopContext();

        $supplier = Supplier::query()->create([
            'name' => 'स्थानीय सप्लायर',
            'created_by' => $user->id,
        ]);

        $purchase = Purchase::query()->create([
            'supplier_id' => $supplier->id,
            'document_number' => 'PUR-2026-000001',
            'purchase_date' => '2026-12-07',
            'status' => Purchase::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        $item = PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => '10.000',
            'unit_cost' => '25.5000',
        ]);

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'LOT-001',
            'identity_key' => 'LOT-001',
            'received_at' => now(),
            'unit_cost' => '25.5000',
            'remaining_qty' => '0.000',
            'created_from_type' => 'purchase',
            'created_from_id' => $purchase->id,
            'created_from_line_id' => $item->id,
            'created_by' => $user->id,
        ]);

        $item->batch_id = $batch->id;
        $item->save();

        $this->assertSame('0.000', $batch->fresh()->remaining_qty);

        $this->assertTrue($purchase->supplier->is($supplier));
        $this->assertTrue($item->product->is($product));
        $this->assertTrue($batch->product->is($product));
        $this->assertTrue($product->batches->contains(fn (ProductBatch $row): bool => $row->is($batch)));
        $this->assertSame((int) $shop->id, (int) $batch->shop_id);
    }

    public function test_posted_purchase_and_its_lines_cannot_be_changed_or_extended(): void
    {
        [, $user, $product] = $this->shopContext();

        $purchase = Purchase::query()->create([
            'document_number' => 'PUR-2026-000002',
            'purchase_date' => '2026-12-07',
            'status' => Purchase::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        $item = PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => '2.000',
            'unit_cost' => '0.0000',
        ]);

        $purchase->status = Purchase::STATUS_POSTED;
        $purchase->save();

        try {
            $purchase->notes = 'अनधिकृत बदलाव';
            $purchase->save();
            $this->fail('Posted purchase update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Posted purchases are immutable.', $exception->getMessage());
        }

        try {
            $item->quantity = '3.000';
            $item->save();
            $this->fail('Posted purchase item update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Items of a posted purchase are immutable.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_cost' => '0.0000',
        ]);
    }

    public function test_posted_opening_stock_document_cannot_be_changed_or_extended(): void
    {
        [, $user, $product] = $this->shopContext();

        $document = OpeningStockDocument::query()->create([
            'document_number' => 'OPN-2026-000001',
            'stock_date' => '2026-12-07',
            'status' => OpeningStockDocument::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        $item = OpeningStockItem::query()->create([
            'opening_stock_document_id' => $document->id,
            'product_id' => $product->id,
            'quantity' => '5.000',
            'unit_cost' => '0.0000',
        ]);

        $document->status = OpeningStockDocument::STATUS_POSTED;
        $document->save();

        try {
            $item->quantity = '4.000';
            $item->save();
            $this->fail('Posted opening stock item update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Items of a posted opening stock document are immutable.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        OpeningStockItem::query()->create([
            'opening_stock_document_id' => $document->id,
            'product_id' => $product->id,
            'quantity' => '1.000',
            'unit_cost' => '0.0000',
        ]);
    }

    public function test_stock_movements_are_append_only_for_model_and_bulk_mutations(): void
    {
        [, $user, $product] = $this->shopContext();

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'OPEN-001',
            'identity_key' => 'OPEN-001',
            'received_at' => now(),
            'unit_cost' => '0.0000',
            'remaining_qty' => '0.000',
            'created_from_type' => 'opening_stock',
            'created_from_id' => 1,
            'created_from_line_id' => 1,
            'created_by' => $user->id,
        ]);

        $this->assertSame('0.000', $batch->fresh()->remaining_qty);

        $movement = StockMovement::query()->create([
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'movement_type' => StockMovement::TYPE_OPENING_STOCK_IN,
            'direction' => 'in',
            'quantity' => '5.000',
            'effective_at' => now(),
            'source_type' => 'opening_stock',
            'source_id' => 1,
            'source_line_id' => 1,
            'actor_id' => $user->id,
            'created_at' => now(),
        ]);

        DB::transaction(function () use ($batch): void {
            $batch->synchronizeRemainingQtyFromLedger();
        });

        $this->assertSame('5.000', $batch->fresh()->remaining_qty);

        try {
            $batch->remaining_qty = '4.000';
            $batch->save();
            $this->fail('Direct product batch balance update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Product batch balances can only be synchronized from the stock movement ledger.', $exception->getMessage());
        }

        try {
            ProductBatch::query()->whereKey($batch->id)->update(['remaining_qty' => '4.000']);
            $this->fail('Bulk product batch balance update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('model lifecycle', $exception->getMessage());
        }

        try {
            $movement->quantity = '4.000';
            $movement->save();
            $this->fail('Stock movement update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Stock movements are immutable.', $exception->getMessage());
        }

        try {
            StockMovement::query()->whereKey($movement->id)->update(['quantity' => '4.000']);
            $this->fail('Bulk stock movement update should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Stock movements are immutable.', $exception->getMessage());
        }

        try {
            StockMovement::query()->whereKey($movement->id)->incrementEach(['quantity' => 1]);
            $this->fail('Bulk stock movement increment should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Stock movements are immutable.', $exception->getMessage());
        }

        try {
            StockMovement::query()->whereKey($movement->id)->decrementEach(['quantity' => 1]);
            $this->fail('Bulk stock movement decrement should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Stock movements are immutable.', $exception->getMessage());
        }

        try {
            StockMovement::query()->insert([
                'shop_id' => $movement->shop_id,
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'movement_type' => StockMovement::TYPE_OPENING_STOCK_IN,
                'direction' => 'in',
                'quantity' => '1.000',
                'effective_at' => now(),
                'source_type' => 'opening_stock',
                'source_id' => 2,
                'source_line_id' => 2,
                'actor_id' => $user->id,
                'created_at' => now(),
            ]);
            $this->fail('Bulk stock movement insert should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Stock movements must be created through model lifecycle operations.', $exception->getMessage());
        }

        try {
            StockMovement::query()->insertGetId([
                'shop_id' => $movement->shop_id,
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'movement_type' => StockMovement::TYPE_OPENING_STOCK_IN,
                'direction' => 'in',
                'quantity' => '1.000',
                'effective_at' => now(),
                'source_type' => 'opening_stock',
                'source_id' => 3,
                'source_line_id' => 3,
                'actor_id' => $user->id,
                'created_at' => now(),
            ]);
            $this->fail('Direct stock movement insertGetId should be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Stock movements must be created through model lifecycle operations.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        StockMovement::query()->whereKey($movement->id)->delete();
    }

    public function test_stock_movement_posting_service_updates_projection_and_blocks_negative_stock(): void
    {
        [, $user, $product] = $this->shopContext();

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'SERVICE-001',
            'identity_key' => 'SERVICE-001',
            'received_at' => now(),
            'unit_cost' => '12.5000',
            'created_from_type' => 'purchase',
            'created_from_id' => 10,
            'created_from_line_id' => 10,
            'created_by' => $user->id,
        ]);

        $service = app(StockMovementPostingService::class);

        $inbound = $service->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            '10.000',
            now(),
            'purchase',
            10,
            10,
            $user->id,
        );

        $this->assertSame('in', $inbound->direction);
        $this->assertSame('10.000', $batch->fresh()->remaining_qty);

        $outbound = $service->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_SALE_OUT,
            '3.125',
            now(),
            'sale',
            11,
            11,
            $user->id,
        );

        $this->assertSame('out', $outbound->direction);
        $this->assertSame('6.875', $batch->fresh()->remaining_qty);
        $this->assertSame(2, StockMovement::query()->where('batch_id', $batch->id)->count());

        try {
            $service->post(
                $product->id,
                $batch->id,
                StockMovement::TYPE_SALE_OUT,
                '7.000',
                now(),
                'sale',
                12,
                12,
                $user->id,
            );
            $this->fail('A stock-out that exceeds the batch balance must be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Insufficient non-negative batch stock for this movement.', $exception->getMessage());
        }

        $this->assertSame('6.875', $batch->fresh()->remaining_qty);
        $this->assertSame(2, StockMovement::query()->where('batch_id', $batch->id)->count());
    }

    public function test_stock_movement_posting_service_rejects_quantity_precision_beyond_three_decimals(): void
    {
        [, $user, $product] = $this->shopContext();

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'PRECISION-001',
            'identity_key' => 'PRECISION-001',
            'received_at' => now(),
            'unit_cost' => '0.0000',
            'created_from_type' => 'purchase',
            'created_from_id' => 20,
            'created_from_line_id' => 20,
            'created_by' => $user->id,
        ]);

        try {
            app(StockMovementPostingService::class)->post(
                $product->id,
                $batch->id,
                StockMovement::TYPE_PURCHASE_IN,
                '1.0001',
                now(),
                'purchase',
                20,
                20,
                $user->id,
            );
            $this->fail('Stock quantities beyond three decimal places must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Stock quantities must be non-negative and have at most three decimal places.', $exception->getMessage());
        }

        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
        $this->assertSame(0, StockMovement::query()->where('batch_id', $batch->id)->count());
    }

    public function test_stock_movement_posting_is_idempotent_for_identical_requests(): void
    {
        [, $user, $product] = $this->shopContext();

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'IDEMPOTENT-001',
            'identity_key' => 'IDEMPOTENT-001',
            'received_at' => now(),
            'unit_cost' => '4.2500',
            'created_from_type' => 'purchase',
            'created_from_id' => 30,
            'created_from_line_id' => 30,
            'created_by' => $user->id,
        ]);

        $effectiveAt = now();
        $key = hash('sha256', 'purchase-line-30-stock-in');
        $service = app(StockMovementPostingService::class);

        $first = $service->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            '8.000',
            $effectiveAt,
            'purchase',
            30,
            30,
            $user->id,
            $key,
            ['source' => 'supplier-import', 'details' => ['invoice' => 'A-30', 'row' => 1]],
        );

        $replay = $service->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            '8.000',
            $effectiveAt,
            'purchase',
            30,
            30,
            $user->id,
            $key,
            ['details' => ['row' => 1, 'invoice' => 'A-30'], 'source' => 'supplier-import'],
        );

        $this->assertSame($first->id, $replay->id);
        $this->assertSame('8.000', $batch->fresh()->remaining_qty);
        $this->assertSame(1, StockMovement::query()->where('batch_id', $batch->id)->count());

        $idempotency = DB::table('inventory_idempotency_keys')
            ->where('shop_id', $batch->shop_id)
            ->where('operation_type', 'stock_movement.post')
            ->where('key_hash', $key)
            ->first();

        $this->assertSame('COMPLETED', $idempotency->status);
        $this->assertSame(StockMovement::class, $idempotency->resource_type);
        $this->assertSame($first->id, (int) $idempotency->resource_id);
    }

    public function test_stock_movement_idempotency_key_rejects_a_different_request(): void
    {
        [, $user, $product] = $this->shopContext();

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'IDEMPOTENT-002',
            'identity_key' => 'IDEMPOTENT-002',
            'received_at' => now(),
            'unit_cost' => '4.2500',
            'created_from_type' => 'purchase',
            'created_from_id' => 31,
            'created_from_line_id' => 31,
            'created_by' => $user->id,
        ]);

        $effectiveAt = now();
        $key = hash('sha256', 'purchase-line-31-stock-in');
        $service = app(StockMovementPostingService::class);

        $service->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            '8.000',
            $effectiveAt,
            'purchase',
            31,
            31,
            $user->id,
            $key,
        );

        try {
            $service->post(
                $product->id,
                $batch->id,
                StockMovement::TYPE_PURCHASE_IN,
                '9.000',
                $effectiveAt,
                'purchase',
                31,
                31,
                $user->id,
                $key,
            );
            $this->fail('An idempotency key cannot be reused for a different request.');
        } catch (LogicException $exception) {
            $this->assertSame(
                'Idempotency key was already used for a different stock movement request.',
                $exception->getMessage(),
            );
        }

        $this->assertSame('8.000', $batch->fresh()->remaining_qty);
        $this->assertSame(1, StockMovement::query()->where('batch_id', $batch->id)->count());
    }

    public function test_fefo_allocation_uses_expiry_then_received_time_then_batch_id_and_excludes_expired_batches(): void
    {
        [$shop, $user, $product] = $this->shopContext();
        $shop->timezone = 'Asia/Kolkata';
        $shop->save();

        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'Asia/Kolkata'));

        try {
            $laterExpiry = $this->receiveBatch($product, $user, 'FEFO-LATE', '4.000', '2026-12-20', 501);
            $olderReceipt = $this->receiveBatch($product, $user, 'FEFO-EARLY-RECEIPT', '3.000', '2026-12-10', 502, '2026-12-01 09:00:00');
            $newerReceipt = $this->receiveBatch($product, $user, 'FEFO-NEW-RECEIPT', '5.000', '2026-12-10', 503, '2026-12-02 09:00:00');
            $noExpiry = $this->receiveBatch($product, $user, 'FEFO-NO-EXPIRY', '6.000', null, 504);
            $expired = $this->receiveBatch($product, $user, 'FEFO-EXPIRED', '9.000', '2026-12-06', 505);

            $allocations = app(BatchAvailabilityService::class)->allocate($product, '9.500');

            $this->assertSame(
                [$olderReceipt->id, $newerReceipt->id, $laterExpiry->id],
                array_map(fn (array $allocation): int => (int) $allocation['batch']->id, $allocations),
            );
            $this->assertSame(['3.000', '5.000', '1.500'], array_column($allocations, 'quantity'));
            $this->assertNotContains($expired->id, array_map(fn (array $allocation): int => (int) $allocation['batch']->id, $allocations));
            $this->assertSame('6.000', $noExpiry->remaining_qty);
            $this->assertSame('3.000', $olderReceipt->fresh()->remaining_qty);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_fefo_allocation_is_read_only_and_throws_with_available_quantity_when_stock_is_insufficient(): void
    {
        [, $user, $product] = $this->shopContext();
        $batch = $this->receiveBatch($product, $user, 'FEFO-SHORT', '2.125', null, 511);

        try {
            app(BatchAvailabilityService::class)->allocate($product, '3.000');
            $this->fail('Allocation must reject a request larger than eligible stock.');
        } catch (InsufficientStockException $exception) {
            $this->assertSame($product->id, $exception->productId);
            $this->assertSame('3.000', $exception->requestedQuantity);
            $this->assertSame('2.125', $exception->availableQuantity);
        }

        $this->assertSame('2.125', $batch->fresh()->remaining_qty);
        $this->assertSame(1, StockMovement::query()->where('batch_id', $batch->id)->count());
    }

    public function test_inventory_alerts_apply_shop_default_and_product_override_using_shop_local_date(): void
    {
        [$shop, $user, $product] = $this->shopContext();
        $shop->timezone = 'Asia/Kolkata';
        $shop->save();

        Carbon::setTestNow(Carbon::parse('2026-12-07 00:15:00', 'Asia/Kolkata'));

        try {
            InventorySetting::query()->create([
                'default_expiry_alert_days' => 5,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $product->minimum_stock_qty = 10;
            $product->expiry_alert_days = 1;
            $product->save();

            $soon = $this->receiveBatch($product, $user, 'ALERT-SOON', '4.000', '2026-12-08', 521);
            $expired = $this->receiveBatch($product, $user, 'ALERT-EXPIRED', '2.000', '2026-12-06', 522);
            $this->receiveBatch($product, $user, 'ALERT-OUTSIDE', '3.000', '2026-12-20', 523);
            $this->receiveBatch($product, $user, 'ALERT-NO-EXPIRY', '1.000', null, 524);

            $defaultProduct = Product::query()->create([
                'name' => 'डीएपी',
                'unit_id' => $product->unit_id,
                'selling_price' => '1200.00',
                'expiry_applicable' => false,
                'expiry_alert_days' => null,
            ]);
            $defaultBatch = $this->receiveBatch($defaultProduct, $user, 'ALERT-DEFAULT', '1.000', '2026-12-12', 525);

            $alerts = app(InventoryAlertQueryService::class);
            $expiryRows = $alerts->expiryAlerts()->keyBy(fn (array $row): int => (int) $row['batch']->id);

            $this->assertSame('expired', $expiryRows[$expired->id]['status']);
            $this->assertSame('expiring_soon', $expiryRows[$soon->id]['status']);
            $this->assertSame(1, $expiryRows[$soon->id]['effective_alert_days']);
            $this->assertSame('expiring_soon', $expiryRows[$defaultBatch->id]['status']);
            $this->assertSame(5, $expiryRows[$defaultBatch->id]['effective_alert_days']);
            $this->assertArrayNotHasKey($this->getBatchIdByCode('ALERT-OUTSIDE'), $expiryRows->all());

            $lowStock = $alerts->lowStockAlerts()->firstWhere('product.id', $product->id);
            $this->assertNotNull($lowStock);
            $this->assertSame('8.000', $lowStock['available_quantity']);
            $this->assertSame(10, $lowStock['minimum_stock_qty']);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function getBatchIdByCode(string $code): int
    {
        return (int) ProductBatch::query()->where('batch_code', $code)->value('id');
    }

    public function test_stock_movement_quantity_conversion_supports_full_decimal_range_without_integer_overflow(): void
    {
        [, $user, $product] = $this->shopContext();

        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => 'MAX-QUANTITY-001',
            'identity_key' => 'MAX-QUANTITY-001',
            'received_at' => now(),
            'unit_cost' => '0.0000',
            'created_from_type' => 'purchase',
            'created_from_id' => 32,
            'created_from_line_id' => 32,
            'created_by' => $user->id,
        ]);

        $movement = app(StockMovementPostingService::class)->post(
            $product->id,
            $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            '999999999999999.999',
            now(),
            'purchase',
            32,
            32,
            $user->id,
        );

        $this->assertSame('999999999999999.999', $movement->quantity);
        $this->assertSame('999999999999999.999', $batch->fresh()->remaining_qty);
    }

    public function test_inventory_document_numbers_are_separate_by_type_year_and_shop(): void
    {
        [$shopA] = $this->shopContext();
        $service = app(InventoryDocumentNumberService::class);
        $date = Carbon::parse('2026-12-07');

        $this->assertSame('PUR-2026-000001', $service->next('purchase', $date));
        $this->assertSame('PUR-2026-000002', $service->next('purchase', $date));
        $this->assertSame('OPN-2026-000001', $service->next('opening_stock', $date));
        $this->assertSame('PUR-2027-000001', $service->next('purchase', Carbon::parse('2027-01-01')));

        $shopB = Shop::factory()->create();
        app(CurrentShop::class)->set($shopB);

        $this->assertSame('PUR-2026-000001', $service->next('purchase', $date));

        app(CurrentShop::class)->set($shopA);
        $this->assertSame('PUR-2026-000003', $service->next('purchase', $date));
    }

    public function test_inventory_document_number_service_rejects_unknown_types_and_missing_shop(): void
    {
        [$shop] = $this->shopContext();
        $service = app(InventoryDocumentNumberService::class);

        try {
            $service->next('unsupported', Carbon::parse('2026-12-07'));
            $this->fail('Unknown inventory document types must be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Unsupported inventory document type.', $exception->getMessage());
        }

        app(CurrentShop::class)->clear();

        try {
            $service->next('purchase', Carbon::parse('2026-12-07'));
            $this->fail('Document numbers require a current shop.');
        } catch (LogicException $exception) {
            $this->assertSame('A current shop context is required to generate an inventory document number.', $exception->getMessage());
        } finally {
            app(CurrentShop::class)->set($shop);
        }
    }

    public function test_purchase_posting_creates_batch_and_inbound_movement_atomically_and_is_idempotent(): void
    {
        [, $user, $product] = $this->shopContext();

        $purchase = Purchase::query()->create([
            'document_number' => 'PUR-2026-000010',
            'purchase_date' => '2026-12-07',
            'status' => Purchase::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        $item = PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'batch_code' => 'LOT-POST-001',
            'quantity' => '12.500',
            'unit_cost' => '20.0000',
        ]);

        $service = app(PurchasePostingService::class);
        $posted = $service->post($purchase->id, $user->id);

        $this->assertSame(Purchase::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->posted_at);
        $this->assertSame($user->id, (int) $posted->posted_by);
        $this->assertSame(1, StockMovement::query()->where('source_type', 'purchase')->where('source_id', $purchase->id)->count());
        $this->assertSame('12.500', ProductBatch::query()->where('product_id', $product->id)->where('identity_key', 'LOT-POST-001')->value('remaining_qty'));
        $this->assertNotNull($item->fresh()->batch_id);

        $service->post($purchase->id, $user->id);

        $this->assertSame(1, StockMovement::query()->where('source_type', 'purchase')->where('source_id', $purchase->id)->count());
        $this->assertSame('12.500', ProductBatch::query()->where('product_id', $product->id)->where('identity_key', 'LOT-POST-001')->value('remaining_qty'));
    }

    public function test_purchase_posting_rolls_back_all_stock_when_any_line_is_invalid(): void
    {
        [, $user, $product] = $this->shopContext();
        $product->forceFill(['expiry_applicable' => true])->save();

        $purchase = Purchase::query()->create([
            'document_number' => 'PUR-2026-000011',
            'purchase_date' => '2026-12-07',
            'status' => Purchase::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'batch_code' => 'LOT-ROLLBACK-001',
            'quantity' => '5.000',
            'unit_cost' => '10.0000',
            'expiry_date' => '2027-01-01',
        ]);

        PurchaseItem::query()->create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'batch_code' => 'LOT-ROLLBACK-002',
            'quantity' => '3.000',
            'unit_cost' => '10.0000',
            'expiry_date' => null,
        ]);

        try {
            app(PurchasePostingService::class)->post($purchase->id, $user->id);
            $this->fail('A purchase line without required expiry must fail posting.');
        } catch (ValidationException) {
            $this->assertSame(Purchase::STATUS_DRAFT, $purchase->fresh()->status);
            $this->assertSame(0, ProductBatch::query()->where('product_id', $product->id)->count());
            $this->assertSame(0, StockMovement::query()->where('source_type', 'purchase')->where('source_id', $purchase->id)->count());
        }
    }

    public function test_opening_stock_posting_creates_batch_and_movement_once(): void
    {
        [, $user, $product] = $this->shopContext();

        $document = OpeningStockDocument::query()->create([
            'document_number' => 'OPN-2026-000010',
            'stock_date' => '2026-12-07',
            'status' => OpeningStockDocument::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        $item = OpeningStockItem::query()->create([
            'opening_stock_document_id' => $document->id,
            'product_id' => $product->id,
            'batch_code' => 'OPEN-LOT-001',
            'quantity' => '18.250',
            'unit_cost' => '15.2500',
        ]);

        $service = app(OpeningStockPostingService::class);
        $posted = $service->post($document->id, $user->id);

        $this->assertSame(OpeningStockDocument::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->posted_at);
        $this->assertSame($user->id, (int) $posted->posted_by);
        $this->assertNotNull($item->fresh()->batch_id);
        $this->assertSame('18.250', ProductBatch::query()->where('product_id', $product->id)->where('identity_key', 'OPEN-LOT-001')->value('remaining_qty'));
        $this->assertSame(1, StockMovement::query()->where('source_type', 'opening_stock')->where('source_id', $document->id)->count());

        $service->post($document->id, $user->id);

        $this->assertSame('18.250', ProductBatch::query()->where('product_id', $product->id)->where('identity_key', 'OPEN-LOT-001')->value('remaining_qty'));
        $this->assertSame(1, StockMovement::query()->where('source_type', 'opening_stock')->where('source_id', $document->id)->count());
    }

    public function test_opening_stock_rejects_existing_product_batch_and_rolls_back_all_lines(): void
    {
        [, $user, $product] = $this->shopContext();
        $existingBatch = $this->receiveBatch($product, $user, 'ALREADY-OPENED', '4.000', null, 901);

        $document = OpeningStockDocument::query()->create([
            'document_number' => 'OPN-2026-000011',
            'stock_date' => '2026-12-07',
            'status' => OpeningStockDocument::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        OpeningStockItem::query()->create([
            'opening_stock_document_id' => $document->id,
            'product_id' => $product->id,
            'batch_code' => 'NEW-OPENING-LOT',
            'quantity' => '2.000',
            'unit_cost' => '10.0000',
        ]);

        OpeningStockItem::query()->create([
            'opening_stock_document_id' => $document->id,
            'product_id' => $product->id,
            'batch_code' => 'ALREADY-OPENED',
            'quantity' => '3.000',
            'unit_cost' => '10.0000',
        ]);

        try {
            app(OpeningStockPostingService::class)->post($document->id, $user->id);
            $this->fail('An existing product batch must not receive opening stock.');
        } catch (ValidationException) {
            $this->assertSame(OpeningStockDocument::STATUS_DRAFT, $document->fresh()->status);
            $this->assertNull($document->items()->first()->batch_id);
            $this->assertSame(1, StockMovement::query()->where('source_type', 'purchase')->where('source_id', 901)->count());
            $this->assertSame(0, StockMovement::query()->where('source_type', 'opening_stock')->where('source_id', $document->id)->count());
            $this->assertSame('4.000', $existingBatch->fresh()->remaining_qty);
        }
    }

    public function test_opening_stock_requires_expiry_for_expiry_applicable_products(): void
    {
        [, $user, $product] = $this->shopContext();
        $product->forceFill(['expiry_applicable' => true])->save();

        $document = OpeningStockDocument::query()->create([
            'document_number' => 'OPN-2026-000012',
            'stock_date' => '2026-12-07',
            'status' => OpeningStockDocument::STATUS_DRAFT,
            'created_by' => $user->id,
        ]);

        OpeningStockItem::query()->create([
            'opening_stock_document_id' => $document->id,
            'product_id' => $product->id,
            'batch_code' => 'EXPIRY-MISSING',
            'quantity' => '1.000',
            'unit_cost' => '0.0000',
        ]);

        try {
            app(OpeningStockPostingService::class)->post($document->id, $user->id);
            $this->fail('Expiry-applicable products must have an expiry date on every batch.');
        } catch (ValidationException) {
            $this->assertSame(OpeningStockDocument::STATUS_DRAFT, $document->fresh()->status);
            $this->assertSame(0, ProductBatch::query()->where('product_id', $product->id)->count());
            $this->assertSame(0, StockMovement::query()->where('source_type', 'opening_stock')->where('source_id', $document->id)->count());
        }
    }

}
