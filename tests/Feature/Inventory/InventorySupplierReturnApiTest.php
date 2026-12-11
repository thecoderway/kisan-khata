<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Supplier;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventorySupplierReturnApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupShop(): array
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($shop);
        $unitId = (int) DB::table('units')->where('shop_id', $shop->id)->where('unit_code', 'kg')->value('id');
        $product = Product::query()->create([
            'name' => 'यूरिया',
            'unit_id' => $unitId,
            'selling_price' => '275.50',
            'expiry_applicable' => false,
        ]);
        Sanctum::actingAs($owner, ['app']);
        $supplier = $this->postJson('/api/v1/inventory/suppliers', ['name' => 'किसान सेवा केंद्र'])
            ->assertCreated()->json('data');

        return [$shop, $owner, $product, $supplier];
    }

    private function createPostedPurchase(Product $product, User $owner, int $supplierId): array
    {
        $response = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-10',
            'supplier_id' => $supplierId,
            'items' => [[
                'product_id' => $product->id,
                'batch_code' => 'SUPPLIER-LOT-01',
                'quantity' => '12.500',
                'unit_cost' => '20.0000',
                'manufacturing_date' => null,
                'expiry_date' => null,
            ]],
        ])->assertCreated();

        $purchaseId = (int) $response->json('data.id');
        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")->assertOk();
        $purchaseItem = DB::table('purchase_items')
            ->where('shop_id', $owner->shop_id)
            ->where('purchase_id', $purchaseId)->first();

        return [
            'purchase_id' => $purchaseId,
            'purchase_item_id' => (int) $purchaseItem->id,
            'batch_id' => (int) $purchaseItem->batch_id,
        ];
    }

    private function returnPayload(int $supplierId, Product $product, array $purchase, string $quantity = '2.500'): array
    {
        return [
            'supplier_id' => $supplierId,
            'return_date' => '2026-12-11',
            'notes' => 'Supplier को माल वापस',
            'items' => [[
                'purchase_id' => $purchase['purchase_id'],
                'purchase_item_id' => $purchase['purchase_item_id'],
                'product_id' => $product->id,
                'batch_id' => $purchase['batch_id'],
                'quantity' => $quantity,
                'reason' => 'पैक खराब था',
            ]],
        ];
    }

    public function test_owner_can_post_purchase_supplier_return_once_without_financial_effects(): void
    {
        [, $owner, $product, $supplier] = $this->setupShop();
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);

        $created = $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase))
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.supplier.name', 'किसान सेवा केंद्र');
        $returnId = (int) $created->json('data.id');

        $this->postJson("/api/v1/inventory/supplier-returns/{$returnId}/post")
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame('10.000', DB::table('product_batches')->where('id', $purchase['batch_id'])->value('remaining_qty'));
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'inventory_supplier_return')->where('movement_type', 'supplier_return_out')->count());

        $this->postJson("/api/v1/inventory/supplier-returns/{$returnId}/post")->assertOk();
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'inventory_supplier_return')->count());
        $this->assertSame(0, DB::table('payments')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('sales')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('financial_transactions')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('ledger_entries')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('customer_accounts')->where('shop_id', $owner->shop_id)->count());
    }

    public function test_return_rejects_purchase_supplier_mismatch_and_ineligible_batch_origins(): void
    {
        [, $owner, $product, $supplier] = $this->setupShop();
        $otherSupplier = $this->postJson('/api/v1/inventory/suppliers', ['name' => 'दूसरा सप्लायर'])
            ->assertCreated()->json('data');
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);

        $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $otherSupplier['id'], $product, $purchase))
            ->assertUnprocessable();

        $opening = $this->postJson('/api/v1/inventory/opening-stocks', [
            'stock_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id, 'batch_code' => 'OPENING-LOT',
                'quantity' => '5.000', 'unit_cost' => '10.0000',
            ]],
        ])->assertCreated();
        $this->postJson('/api/v1/inventory/opening-stocks/'.$opening->json('data.id').'/post')->assertOk();
        $openingBatch = (int) DB::table('product_batches')->where('shop_id', $owner->shop_id)->where('identity_key', 'OPENING-LOT')->value('id');

        $payload = $this->returnPayload((int) $supplier['id'], $product, $purchase);
        $payload['items'][0]['purchase_id'] = $purchase['purchase_id'];
        $payload['items'][0]['purchase_item_id'] = $purchase['purchase_item_id'];
        $payload['items'][0]['batch_id'] = $openingBatch;
        $this->postJson('/api/v1/inventory/supplier-returns', $payload)->assertUnprocessable();

        $adjustment = $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => '2026-12-10',
            'reason' => 'समायोजन से नया बैच',
            'items' => [[
                'product_id' => $product->id, 'adjustment_type' => 'adjustment_in',
                'batch_mode' => 'new_batch', 'batch_code' => 'ADJUSTMENT-LOT',
                'quantity' => '3.000', 'unit_cost' => '10.0000',
            ]],
        ])->assertCreated();
        $this->postJson('/api/v1/inventory/adjustments/'.$adjustment->json('data.id').'/post')->assertOk();
        $adjustmentBatch = (int) DB::table('product_batches')->where('shop_id', $owner->shop_id)->where('identity_key', 'ADJUSTMENT-LOT')->value('id');
        $payload['items'][0]['batch_id'] = $adjustmentBatch;
        $this->postJson('/api/v1/inventory/supplier-returns', $payload)->assertUnprocessable();
    }

    public function test_inactive_supplier_cannot_be_selected_but_posted_history_keeps_snapshot_name(): void
    {
        [, $owner, $product, $supplier] = $this->setupShop();
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);
        $draft = $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase))
            ->assertCreated();
        $returnId = (int) $draft->json('data.id');

        $this->postJson('/api/v1/inventory/suppliers/'.$supplier['id'].'/deactivate')->assertOk();
        $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase))
            ->assertUnprocessable()->assertJsonValidationErrors(['supplier_id']);

        $this->postJson("/api/v1/inventory/supplier-returns/{$returnId}/post")->assertOk();
        $this->getJson("/api/v1/inventory/supplier-returns/{$returnId}")
            ->assertOk()->assertJsonPath('data.supplier.name', 'किसान सेवा केंद्र');
    }

    public function test_staff_is_read_only_and_cross_shop_purchase_references_are_rejected(): void
    {
        [$shop, $owner, $product, $supplier] = $this->setupShop();
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);
        $staff = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF, 'is_active' => true]);
        Sanctum::actingAs($staff, ['app']);
        $this->getJson('/api/v1/inventory/supplier-returns')->assertOk();
        $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase))
            ->assertForbidden();

        $otherShop = Shop::factory()->create();
        app(CurrentShop::class)->set($otherShop);
        $otherOwner = User::factory()->create(['shop_id' => $otherShop->id, 'role' => User::ROLE_OWNER, 'is_active' => true]);
        Sanctum::actingAs($otherOwner, ['app']);
        $foreignSupplier = Supplier::query()->create(['name' => 'अन्य दुकान', 'is_active' => true]);
        $payload = $this->returnPayload((int) $foreignSupplier->id, $product, $purchase);
        $this->postJson('/api/v1/inventory/supplier-returns', $payload)->assertUnprocessable();
    }

    public function test_cannot_return_more_than_purchase_quantity_or_duplicate_purchase_line(): void
    {
        [, $owner, $product, $supplier] = $this->setupShop();
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);
        $payload = $this->returnPayload((int) $supplier['id'], $product, $purchase, '13.000');
        $created = $this->postJson('/api/v1/inventory/supplier-returns', $payload)->assertCreated();
        $this->postJson('/api/v1/inventory/supplier-returns/'.$created->json('data.id').'/post')->assertUnprocessable();
        $this->assertSame('12.500', DB::table('product_batches')->where('id', $purchase['batch_id'])->value('remaining_qty'));

        $payload = $this->returnPayload((int) $supplier['id'], $product, $purchase, '1.000');
        $payload['items'][] = $payload['items'][0];
        $this->postJson('/api/v1/inventory/supplier-returns', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['items.1.purchase_item_id']);
    }

    public function test_supplier_return_accepts_exact_cumulative_decimal_quantity(): void
    {
        [, $owner, $product, $supplier] = $this->setupShop();
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);

        $firstReturn = $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase, '10.001'))
            ->assertCreated();
        $this->postJson('/api/v1/inventory/supplier-returns/'.$firstReturn->json('data.id').'/post')
            ->assertOk();

        $secondReturn = $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase, '2.499'))
            ->assertCreated();
        $this->postJson('/api/v1/inventory/supplier-returns/'.$secondReturn->json('data.id').'/post')
            ->assertOk()->assertJsonPath('data.status', 'posted');

        $this->assertSame('0.000', DB::table('product_batches')->where('id', $purchase['batch_id'])->value('remaining_qty'));
        $this->assertSame(2, DB::table('stock_movements')->where('source_type', 'inventory_supplier_return')->where('movement_type', 'supplier_return_out')->count());
    }

    public function test_supplier_return_rejects_one_milliunit_above_exact_remaining_purchase_quantity(): void
    {
        [, $owner, $product, $supplier] = $this->setupShop();
        $purchase = $this->createPostedPurchase($product, $owner, (int) $supplier['id']);

        $firstReturn = $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase, '10.001'))
            ->assertCreated();
        $this->postJson('/api/v1/inventory/supplier-returns/'.$firstReturn->json('data.id').'/post')
            ->assertOk();

        $excessReturn = $this->postJson('/api/v1/inventory/supplier-returns', $this->returnPayload((int) $supplier['id'], $product, $purchase, '2.500'))
            ->assertCreated();
        $this->postJson('/api/v1/inventory/supplier-returns/'.$excessReturn->json('data.id').'/post')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        $this->assertSame('2.499', DB::table('product_batches')->where('id', $purchase['batch_id'])->value('remaining_qty'));
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'inventory_supplier_return')->where('movement_type', 'supplier_return_out')->count());
    }

}
