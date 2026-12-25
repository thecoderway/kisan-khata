<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\InventorySetting;
use App\Modules\Inventory\Domain\Models\OpeningStockDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Purchase;
use App\Modules\Inventory\Domain\Models\Supplier;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private function shopProductAndOwner(): array
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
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

        return [$shop, $owner, $product];
    }

    private function itemPayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product->id,
            'batch_code' => 'DOC-LOT-01',
            'quantity' => '12.500',
            'unit_cost' => '0.0000',
            'manufacturing_date' => null,
            'expiry_date' => null,
        ], $overrides);
    }

    public function test_purchase_draft_has_no_stock_effect_until_posted_and_posting_is_idempotent(): void
    {
        [, $owner, $product] = $this->shopProductAndOwner();
        Sanctum::actingAs($owner, ['app']);

        $response = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-07',
            'items' => [$this->itemPayload($product)],
        ])->assertCreated()
            ->assertJsonPath('data.status', Purchase::STATUS_DRAFT)
            ->assertJsonPath('data.document_number', 'PUR-2026-000001');

        $purchaseId = (int) $response->json('data.id');
        $this->assertSame(0, DB::table('product_batches')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('stock_movements')->where('shop_id', $owner->shop_id)->count());

        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")
            ->assertOk()
            ->assertJsonPath('data.status', Purchase::STATUS_POSTED);

        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")
            ->assertOk()
            ->assertJsonPath('data.status', Purchase::STATUS_POSTED);

        $this->assertSame('12.500', DB::table('product_batches')->where('shop_id', $owner->shop_id)->value('remaining_qty'));
        $this->assertSame(1, DB::table('stock_movements')->where('shop_id', $owner->shop_id)->count());
    }

    public function test_purchase_itc_tax_totals_and_same_batch_different_cost_layers(): void
    {
        [, $owner, $product] = $this->shopProductAndOwner();
        InventorySetting::query()->create([
            'default_expiry_alert_days' => 30,
            'default_itc_eligible' => true,
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
        Sanctum::actingAs($owner, ['app']);

        $payload = [
            'purchase_date' => '2026-12-07',
            'itc_eligible' => true,
            'invoice_total' => '10266.00',
            'invoice_total_manual' => true,
            'items' => [$this->itemPayload($product, [
                'batch_code' => 'TASK260246',
                'quantity' => '60.000',
                'unit_cost' => '145.0000',
                'expiry_date' => null,
                'cgst_rate' => '9.00',
                'sgst_rate' => '9.00',
                'igst_rate' => '0.00',
            ])],
        ];

        $first = $this->postJson('/api/v1/inventory/purchases', $payload)
            ->assertCreated()
            ->assertJsonPath('data.itc_eligible', true)
            ->assertJsonPath('data.taxable_total', '8700.00')
            ->assertJsonPath('data.cgst_total', '783.00')
            ->assertJsonPath('data.sgst_total', '783.00')
            ->assertJsonPath('data.igst_total', '0.00')
            ->assertJsonPath('data.invoice_total', '10266.00');

        $firstId = (int) $first->json('data.id');
        $this->postJson("/api/v1/inventory/purchases/{$firstId}/post")
            ->assertOk()
            ->assertJsonPath('data.itc_eligible_snapshot', true);

        $firstBatch = DB::table('product_batches')
            ->where('shop_id', $owner->shop_id)
            ->where('identity_key', 'TASK260246')
            ->first();
        $this->assertSame('145.0000', $firstBatch->unit_cost);

        $second = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-08',
            'itc_eligible' => false,
            'items' => [$this->itemPayload($product, [
                'batch_code' => 'TASK260246',
                'quantity' => '60.000',
                'unit_cost' => '145.0000',
                'cgst_rate' => '9.00',
                'sgst_rate' => '9.00',
            ])],
        ])->assertCreated()
            ->assertJsonPath('data.itc_eligible', false)
            ->assertJsonPath('data.invoice_total', '10266.00');

        $secondId = (int) $second->json('data.id');
        $this->postJson("/api/v1/inventory/purchases/{$secondId}/post")
            ->assertOk()
            ->assertJsonPath('data.itc_eligible_snapshot', false);

        $layers = DB::table('product_batches')
            ->where('shop_id', $owner->shop_id)
            ->where('product_id', $product->id)
            ->where('identity_key', 'TASK260246')
            ->orderBy('unit_cost')
            ->get();
        $this->assertCount(2, $layers);
        $this->assertSame('145.0000', $layers[0]->unit_cost);
        $this->assertSame('171.1000', $layers[1]->unit_cost);

        $this->assertSame(0, DB::table('sales')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('payments')->where('shop_id', $owner->shop_id)->count());
    }

    public function test_opening_stock_draft_posts_to_inventory_without_financial_side_effects(): void
    {
        [, $owner, $product] = $this->shopProductAndOwner();
        Sanctum::actingAs($owner, ['app']);

        $response = $this->postJson('/api/v1/inventory/opening-stocks', [
            'stock_date' => '2026-12-07',
            'items' => [$this->itemPayload($product, ['batch_code' => 'OPEN-LOT-01'])],
        ])->assertCreated()
            ->assertJsonPath('data.status', OpeningStockDocument::STATUS_DRAFT)
            ->assertJsonPath('data.document_number', 'OPN-2026-000001');

        $documentId = (int) $response->json('data.id');
        $this->assertSame(0, DB::table('stock_movements')->where('shop_id', $owner->shop_id)->count());

        $this->postJson("/api/v1/inventory/opening-stocks/{$documentId}/post")
            ->assertOk()
            ->assertJsonPath('data.status', OpeningStockDocument::STATUS_POSTED);

        $this->assertSame('12.500', DB::table('product_batches')->where('shop_id', $owner->shop_id)->value('remaining_qty'));
        $this->assertSame(1, DB::table('stock_movements')->where('shop_id', $owner->shop_id)->where('source_type', 'opening_stock')->count());
        $this->assertSame(0, DB::table('sales')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('payments')->where('shop_id', $owner->shop_id)->count());
    }

    public function test_purchase_register_includes_supplier_name_and_opening_stock_has_no_supplier(): void
    {
        [, $owner, $product] = $this->shopProductAndOwner();
        Sanctum::actingAs($owner, ['app']);

        $supplier = Supplier::query()->create([
            'name' => 'श्री बालाजी ट्रेडर्स',
            'is_active' => true,
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-07',
            'supplier_id' => $supplier->id,
            'items' => [$this->itemPayload($product)],
        ])->assertCreated();

        $this->getJson('/api/v1/inventory/purchases')
            ->assertOk()
            ->assertJsonPath('data.0.supplier.name', 'श्री बालाजी ट्रेडर्स');

        $this->postJson('/api/v1/inventory/opening-stocks', [
            'stock_date' => '2026-12-07',
            'items' => [$this->itemPayload($product, ['batch_code' => 'OPEN-NO-SUPPLIER'])],
        ])->assertCreated();

        $this->getJson('/api/v1/inventory/opening-stocks')
            ->assertOk()
            ->assertJsonMissingPath('data.0.supplier');
    }

    public function test_staff_can_read_inventory_documents_but_cannot_create_or_post_them(): void
    {
        [$shop, $owner, $product] = $this->shopProductAndOwner();
        Sanctum::actingAs($owner, ['app']);

        $response = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-07',
            'items' => [$this->itemPayload($product)],
        ])->assertCreated();
        $purchaseId = (int) $response->json('data.id');

        $staff = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/inventory/purchases')->assertOk();
        $this->getJson("/api/v1/inventory/purchases/{$purchaseId}")->assertOk();
        $this->postJson('/api/v1/inventory/opening-stocks', [
            'stock_date' => '2026-12-07',
            'items' => [$this->itemPayload($product)],
        ])->assertForbidden();
        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")->assertForbidden();
    }

    public function test_stock_management_workspace_is_available_to_staff_with_read_only_controls(): void
    {
        [$shop, $owner] = $this->shopProductAndOwner();
        Sanctum::actingAs($owner, ['app']);

        $this->get('/inventory/stock')
            ->assertOk()
            ->assertSee('स्टॉक प्रबंधन')
            ->assertSee('माल देखें')
            ->assertSee('माल दर्ज करें')
            ->assertSee('वापसी या खराब माल')
            ->assertSee('स्टॉक मिलाएँ')
            ->assertSee('माल आने-जाने का पुराना हिसाब')
            ->assertSee('नई खरीद')
            ->assertSee('स्टॉक मिलान');

        $staff = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);
        $this->actingAs($staff);

        $this->get('/inventory/stock')
            ->assertOk()
            ->assertSee('स्टॉक प्रबंधन')
            ->assertDontSee('नई खरीद')
            ->assertDontSee('ओपनिंग स्टॉक दर्ज करें');
    }

    public function test_document_endpoints_reject_cross_shop_products(): void
    {
        [$shop, $owner] = $this->shopProductAndOwner();
        [, , $otherProduct] = $this->shopProductAndOwner();
        app(CurrentShop::class)->set($shop);
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-07',
            'items' => [$this->itemPayload($otherProduct)],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.product_id']);
    }
}
