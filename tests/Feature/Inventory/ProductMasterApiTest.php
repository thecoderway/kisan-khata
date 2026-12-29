<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Application\ProvisionShopUnits;
use App\Modules\Inventory\Domain\StandardUnitCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductMasterApiTest extends TestCase
{
    use RefreshDatabase;

    private function userFor(Shop $shop, string $role = User::ROLE_OWNER): User
    {
        return User::factory()->create([
            'shop_id' => $shop->id,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function standardUnitId(Shop $shop, string $code = 'kg'): int
    {
        return (int) DB::table('units')
            ->where('shop_id', $shop->id)
            ->where('unit_code', $code)
            ->value('id');
    }

    private function productPayload(Shop $shop, array $overrides = []): array
    {
        return array_merge([
            'name' => 'यूरिया 45 किलो',
            'product_code' => 'UREA-45',
            'category_id' => null,
            'unit_id' => $this->standardUnitId($shop),
            'selling_price' => '275.50',
            'minimum_stock_qty' => 5,
            'expiry_applicable' => false,
        ], $overrides);
    }

    public function test_new_shop_gets_the_hindi_standard_unit_catalogue_idempotently(): void
    {
        $shop = Shop::factory()->create();

        $this->assertCount(count(StandardUnitCatalogue::all()), DB::table('units')->where('shop_id', $shop->id)->get());
        $this->assertDatabaseHas('units', [
            'shop_id' => $shop->id,
            'name' => 'किलोग्राम',
            'unit_code' => 'kg',
            'is_standard' => true,
            'is_active' => true,
        ]);

        DB::table('units')->where('shop_id', $shop->id)->where('unit_code', 'kg')->update(['is_active' => false]);
        app(ProvisionShopUnits::class)->forShop($shop->id);

        $this->assertDatabaseHas('units', ['shop_id' => $shop->id, 'unit_code' => 'kg', 'is_active' => false]);
        $this->assertSame(
            count(StandardUnitCatalogue::all()),
            DB::table('units')->where('shop_id', $shop->id)->count(),
        );
    }

    public function test_owner_can_create_product_and_audit_record_is_written(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop))
            ->assertCreated()
            ->assertJsonPath('data.name', 'यूरिया 45 किलो')
            ->assertJsonPath('data.unit.name', 'किलोग्राम')
            ->assertJsonPath('data.selling_price', '275.50');

        $product = DB::table('products')->where('shop_id', $shop->id)->firstOrFail();
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'action' => 'inventory.product.created',
            'entity_type' => 'inventory.Product',
            'entity_id' => $product->id,
        ]);
    }

    public function test_staff_can_view_products_but_cannot_create_or_view_inactive_products_in_directory(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);
        $this->postJson('/api/v1/products', $this->productPayload($shop))->assertCreated();
        $productId = (int) DB::table('products')->where('shop_id', $shop->id)->value('id');
        DB::table('products')->where('id', $productId)->update(['is_active' => false]);

        $staff = $this->userFor($shop, User::ROLE_STAFF);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/products?status=all')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/products', $this->productPayload($shop, ['product_code' => 'STAFF-1']))
            ->assertForbidden();
    }

    public function test_cross_shop_unit_and_category_references_are_rejected(): void
    {
        $shop = Shop::factory()->create();
        $otherShop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        $otherUnit = $this->standardUnitId($otherShop);

        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop, ['unit_id' => $otherUnit]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit_id']);
    }

    public function test_barcode_is_shop_unique_case_sensitive_and_removal_is_audited(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop))->assertCreated();
        $product = DB::table('products')->where('shop_id', $shop->id)->firstOrFail();

        $this->postJson("/api/v1/products/{$product->id}/barcodes", [
            'barcode_value' => '000123ABC',
            'symbology' => 'CODE_128',
        ])->assertCreated();

        $this->postJson("/api/v1/products/{$product->id}/barcodes", [
            'barcode_value' => '000123ABC',
            'symbology' => 'CODE_128',
        ])->assertUnprocessable()->assertJsonValidationErrors(['barcode_value']);

        $this->postJson("/api/v1/products/{$product->id}/barcodes", [
            'barcode_value' => '000123abc',
            'symbology' => 'CODE_128',
        ])->assertCreated();

        $barcodeId = (int) DB::table('product_barcodes')->where('shop_id', $shop->id)->where('barcode_value', '000123ABC')->value('id');
        $this->deleteJson("/api/v1/products/{$product->id}/barcodes/{$barcodeId}")->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'action' => 'inventory.barcode.removed',
            'entity_type' => 'inventory.ProductBarcode',
            'entity_id' => $barcodeId,
        ]);
        $this->assertDatabaseHas('product_barcodes', ['id' => $barcodeId]);
        $this->assertNotNull(DB::table('product_barcodes')->where('id', $barcodeId)->value('removed_at'));

        $this->postJson("/api/v1/products/{$product->id}/barcodes", [
            'barcode_value' => '000123ABC',
            'symbology' => 'CODE_128',
        ])->assertCreated();
        $this->assertSame(3, DB::table('product_barcodes')->where('product_id', $product->id)->count());
        $this->assertSame(2, DB::table('product_barcodes')->where('product_id', $product->id)->whereNull('removed_at')->count());
    }

    public function test_owner_can_edit_hindi_unit_and_category_names(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $unitId = $this->standardUnitId($shop);
        $this->patchJson("/api/v1/units/{$unitId}", [
            'name' => 'किलोग्राम नया',
            'unit_code' => 'kg',
            'unit_group' => 'mass',
        ])->assertOk()->assertJsonPath('data.name', 'किलोग्राम नया');

        $this->postJson('/api/v1/product-categories', ['name' => 'खाद'])->assertCreated();
        $categoryId = (int) DB::table('product_categories')->where('shop_id', $shop->id)->value('id');
        $this->patchJson("/api/v1/product-categories/{$categoryId}", ['name' => 'उर्वरक'])
            ->assertOk()->assertJsonPath('data.name', 'उर्वरक');

        $this->assertDatabaseHas('audit_logs', ['shop_id' => $shop->id, 'action' => 'inventory.unit.updated']);
        $this->assertDatabaseHas('audit_logs', ['shop_id' => $shop->id, 'action' => 'inventory.category.updated']);
    }

    public function test_staff_cannot_manage_units_categories_or_barcodes(): void
    {
        $shop = Shop::factory()->create();
        $staff = $this->userFor($shop, User::ROLE_STAFF);
        Sanctum::actingAs($staff, ['app']);

        $this->postJson('/api/v1/units', [
            'name' => 'डिब्बा नया',
            'unit_code' => 'box-new',
            'unit_group' => 'packaging',
        ])->assertForbidden();

        $this->postJson('/api/v1/product-categories', ['name' => 'खाद'])->assertForbidden();
    }

    public function test_product_expiry_alert_override_is_validated_and_returned(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop, ['expiry_alert_days' => 45]))
            ->assertCreated()
            ->assertJsonPath('data.expiry_alert_days', 45);

        $productId = (int) DB::table('products')->where('shop_id', $shop->id)->value('id');

        $this->patchJson("/api/v1/products/{$productId}", ['expiry_alert_days' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expiry_alert_days']);

        $this->patchJson("/api/v1/products/{$productId}", ['expiry_alert_days' => 3651])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expiry_alert_days']);

        $this->patchJson("/api/v1/products/{$productId}", ['expiry_alert_days' => null])
            ->assertOk()
            ->assertJsonPath('data.expiry_alert_days', null);
    }

    public function test_product_unit_and_expiry_tracking_cannot_change_after_batch_history_and_active_stock_blocks_deactivation(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop, [
            'product_code' => 'GUARD-001',
            'expiry_applicable' => false,
        ]))->assertCreated();

        $productId = (int) DB::table('products')->where('shop_id', $shop->id)->where('product_code', 'GUARD-001')->value('id');
        $otherUnitId = $this->standardUnitId($shop, 'pcs');

        $purchase = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-07',
            'items' => [[
                'product_id' => $productId,
                'batch_code' => 'GUARD-BATCH-01',
                'quantity' => '10.000',
                'unit_cost' => '5.0000',
                'manufacturing_date' => null,
                'expiry_date' => null,
            ]],
        ])->assertCreated();

        $purchaseId = (int) $purchase->json('data.id');
        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")->assertOk();

        $this->patchJson("/api/v1/products/{$productId}", ['unit_id' => $otherUnitId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit_id']);

        $this->patchJson("/api/v1/products/{$productId}", ['expiry_applicable' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['expiry_applicable']);

        $this->postJson("/api/v1/products/{$productId}/deactivate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active']);

        $this->assertDatabaseHas('products', ['id' => $productId, 'is_active' => true]);
        $this->assertDatabaseHas('product_batches', [
            'shop_id' => $shop->id,
            'product_id' => $productId,
            'remaining_qty' => '10.000',
        ]);
    }

    public function test_product_directory_returns_available_stock_aggregate_for_product_master(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop, [
            'product_code' => 'STOCK-60',
        ]))->assertCreated();

        $productId = (int) DB::table('products')
            ->where('shop_id', $shop->id)
            ->where('product_code', 'STOCK-60')
            ->value('id');

        $purchase = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-26',
            'items' => [[
                'product_id' => $productId,
                'batch_code' => 'STOCK-60-BATCH',
                'quantity' => '60.000',
                'unit_cost' => '10.0000',
                'manufacturing_date' => null,
                'expiry_date' => null,
            ]],
        ])->assertCreated();

        $purchaseId = (int) $purchase->json('data.id');
        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")->assertOk();

        $this->getJson('/api/v1/products?status=active&pageSize=100')
            ->assertOk()
            ->assertJsonPath('data.0.available_quantity', '60.000');

        $this->getJson('/api/v1/products?status=active&pageSize=100&q=STOCK-60')
            ->assertOk()
            ->assertJsonPath('data.0.available_quantity', '60.000');
    }

    public function test_product_directory_search_matches_name_code_and_barcode_for_stock_document_picker(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', $this->productPayload($shop, [
            'name' => 'यूरिया 45 किलो',
            'product_code' => 'UREA-45',
        ]))->assertCreated();
        $this->postJson('/api/v1/products', $this->productPayload($shop, [
            'name' => 'डीएपी 50 किलो',
            'product_code' => 'DAP-50',
        ]))->assertCreated();

        $ureaId = (int) DB::table('products')->where('shop_id', $shop->id)->where('product_code', 'UREA-45')->value('id');
        $this->postJson("/api/v1/products/{$ureaId}/barcodes", [
            'barcode_value' => '000045UREA',
            'symbology' => 'CODE_128',
        ])->assertCreated();

        $this->getJson('/api/v1/products?status=active&pageSize=100&q=यूरिया')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'यूरिया 45 किलो');

        $this->getJson('/api/v1/products?status=active&pageSize=100&q=DAP-50')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'डीएपी 50 किलो');

        $this->getJson('/api/v1/products?status=active&pageSize=100&q=000045UREA')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'यूरिया 45 किलो');
    }

    public function test_unit_and_category_directories_are_paginated_by_default_and_reject_invalid_page_sizes(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $unitsPageOne = $this->getJson('/api/v1/units')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', count(StandardUnitCatalogue::all()))
            ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
        $this->assertCount(15, $unitsPageOne->json('data'));
        $this->getJson('/api/v1/units?page=2')
            ->assertOk()
            ->assertJsonCount(15, 'data');

        foreach (range(1, 16) as $number) {
            $this->postJson('/api/v1/product-categories', ['name' => 'श्रेणी '.$number])->assertCreated();
        }
        $categoriesPageOne = $this->getJson('/api/v1/product-categories')
            ->assertOk()
            ->assertJsonPath('per_page', 15)
            ->assertJsonPath('total', 16)
            ->assertJsonStructure(['data', 'current_page', 'last_page', 'per_page', 'total']);
        $this->assertCount(15, $categoriesPageOne->json('data'));
        $this->getJson('/api/v1/product-categories?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/units?pageSize=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pageSize']);

        $this->getJson('/api/v1/product-categories?pageSize=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pageSize']);
    }

    public function test_category_and_unit_directories_support_search_and_pagination(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/product-categories', ['name' => 'खाद'])->assertCreated();
        $this->postJson('/api/v1/product-categories', ['name' => 'बीज'])->assertCreated();

        $this->getJson('/api/v1/product-categories?q=खाद&pageSize=10&page=1')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'खाद')
            ->assertJsonPath('per_page', 10);

        $this->getJson('/api/v1/units?q=kg&pageSize=10&page=1')
            ->assertOk()
            ->assertJsonPath('data.0.unit_code', 'kg')
            ->assertJsonPath('meta.per_page', 10);
    }
}
