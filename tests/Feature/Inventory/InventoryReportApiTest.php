<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryReportApiTest extends TestCase
{
    use RefreshDatabase;

    private function context(): array
    {
        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $owner = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_OWNER, 'is_active' => true]);
        app(CurrentShop::class)->set($shop);
        $unitId = (int) DB::table('units')->where('shop_id', $shop->id)->where('unit_code', 'kg')->value('id');
        $product = Product::query()->create([
            'name' => 'यूरिया रिपोर्ट', 'product_code' => 'UREA-RPT', 'unit_id' => $unitId,
            'selling_price' => '250.00', 'minimum_stock_qty' => 5, 'expiry_applicable' => true,
        ]);

        return [$shop, $owner, $product];
    }

    private function receive(Product $product, User $owner, string $code, string $quantity, ?string $expiry, int $source): ProductBatch
    {
        $batch = ProductBatch::query()->create([
            'product_id' => $product->id, 'batch_code' => $code, 'identity_key' => $code,
            'received_at' => now(), 'expiry_date' => $expiry, 'unit_cost' => '12.0000',
            'created_from_type' => 'purchase', 'created_from_id' => $source,
            'created_from_line_id' => $source, 'created_by' => $owner->id,
        ]);
        app(StockMovementPostingService::class)->post(
            (int) $product->id, (int) $batch->id, StockMovement::TYPE_PURCHASE_IN,
            $quantity, now(), 'purchase', $source, $source, (int) $owner->id,
        );

        return $batch->fresh();
    }

    public function test_product_stock_report_is_paginated_searchable_and_tenant_scoped(): void
    {
        [$shop, $owner, $product] = $this->context();
        $this->receive($product, $owner, 'RPT-LOT-1', '4.500', '2027-01-01', 9901);
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/inventory/reports/product-stock?q=UREA-RPT&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.summary.low_stock_product_count', 1)
            ->assertJsonPath('data.0.available_quantity', '4.500')
            ->assertJsonPath('data.0.stock_status', 'low');

        $otherShop = Shop::factory()->create();
        $otherOwner = User::factory()->create(['shop_id' => $otherShop->id, 'role' => User::ROLE_OWNER, 'is_active' => true]);
        app(CurrentShop::class)->set($otherShop);
        Sanctum::actingAs($otherOwner, ['app']);
        $this->getJson('/api/v1/inventory/reports/product-stock?q=UREA-RPT')
            ->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_batch_report_filters_expiry_and_returns_page_metadata(): void
    {
        [, $owner, $product] = $this->context();
        $this->receive($product, $owner, 'RPT-ACTIVE', '4.500', '2027-01-01', 9902);
        $this->receive($product, $owner, 'RPT-EXPIRED', '2.000', '2026-01-01', 9903);
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/inventory/reports/batches?expiry=expired')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.batch_code', 'RPT-EXPIRED')
            ->assertJsonPath('data.0.expiry_status', 'expired');

        $this->getJson('/api/v1/inventory/reports/batches?expiry=all&availability=all&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_stock_movement_report_filters_dates_direction_and_aggregates_by_unit(): void
    {
        [, $owner, $product] = $this->context();
        $this->receive($product, $owner, 'RPT-MOVE', '12.345', '2027-01-01', 9904);
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/inventory/reports/stock-movements?movement_type=purchase_in&direction=in&from='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.quantity', '12.345')
            ->assertJsonPath('meta.summary.movement_count', 1)
            ->assertJsonPath('meta.summary.quantity_by_unit.0.in_quantity', '12.345');

        $this->getJson('/api/v1/inventory/reports/stock-movements?from=2026-12-31&to=2026-01-01')
            ->assertUnprocessable();
    }

    public function test_staff_can_read_reports_but_report_routes_do_not_accept_mutation(): void
    {
        [$shop, $owner, $product] = $this->context();
        $this->receive($product, $owner, 'RPT-STAFF', '1.000', '2027-01-01', 9905);
        $staff = User::factory()->create(['shop_id' => $shop->id, 'role' => User::ROLE_STAFF, 'is_active' => true]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/inventory/reports/product-stock')->assertOk();
        $this->postJson('/api/v1/inventory/reports/product-stock', [])->assertStatus(405);
    }

    public function test_all_inventory_register_reports_are_read_only_paginated_and_tenant_scoped(): void
    {
        [, $owner] = $this->context();
        Sanctum::actingAs($owner, ['app']);

        foreach ([
            '/api/v1/inventory/reports/purchases',
            '/api/v1/inventory/reports/customer-returns',
            '/api/v1/inventory/reports/supplier-returns',
            '/api/v1/inventory/reports/adjustments',
            '/api/v1/inventory/reports/write-offs',
        ] as $endpoint) {
            $this->getJson($endpoint.'?per_page=10')
                ->assertOk()
                ->assertJsonPath('meta.current_page', 1)
                ->assertJsonPath('meta.per_page', 10)
                ->assertJsonPath('meta.total', 0);
        }

        foreach ([
            '/api/v1/inventory/reports/purchases',
            '/api/v1/inventory/reports/customer-returns',
            '/api/v1/inventory/reports/supplier-returns',
            '/api/v1/inventory/reports/adjustments',
            '/api/v1/inventory/reports/write-offs',
        ] as $endpoint) {
            $this->postJson($endpoint, [])->assertStatus(405);
        }
    }
    public function test_inventory_reports_workspace_uses_shopkeeper_friendly_groups_and_keeps_all_reports(): void
    {
        [, $owner] = $this->context();
        Sanctum::actingAs($owner, ['app']);

        $this->get('/inventory/reports')
            ->assertOk()
            ->assertSee('माल का हिसाब')
            ->assertSee('दुकान में कितना माल है?')
            ->assertSee('किस माल पर ध्यान देना है?')
            ->assertSee('माल कब आया और कब निकला?')
            ->assertSee('कितना माल वापस या खराब हुआ?')
            ->assertSee('उत्पाद और स्टॉक')
            ->assertSee('बैच का स्टॉक')
            ->assertSee('कम स्टॉक')
            ->assertSee('एक्सपायरी वाला माल')
            ->assertSee('खरीद का रिकॉर्ड')
            ->assertSee('आवक-जावक का हिसाब')
            ->assertSee('ग्राहक से वापसी')
            ->assertSee('सप्लायर को वापसी')
            ->assertSee('स्टॉक मात्रा सुधार')
            ->assertSee('खराब / समाप्त माल')
            ->assertSee('और फ़िल्टर');
    }

}
