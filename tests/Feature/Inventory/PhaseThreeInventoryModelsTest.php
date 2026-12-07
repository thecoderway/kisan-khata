<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\OpeningStockDocument;
use App\Modules\Inventory\Domain\Models\OpeningStockItem;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\PurchaseItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\Supplier;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Stock quantities must be non-negative and have at most three decimal places.', $exception->getMessage());
        }

        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
        $this->assertSame(0, StockMovement::query()->where('batch_id', $batch->id)->count());
    }

}
