<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryStockApiTest extends TestCase
{
    use RefreshDatabase;

    private function shopAndProduct(string $minimumStock = '5'): array
    {
        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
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
            'minimum_stock_qty' => $minimumStock,
            'expiry_applicable' => true,
        ]);

        return [$shop, $owner, $product];
    }

    private function receive(Product $product, User $actor, string $code, string $quantity, ?string $expiryDate, int $sourceId): ProductBatch
    {
        $batch = ProductBatch::query()->create([
            'product_id' => $product->id,
            'batch_code' => $code,
            'identity_key' => $code,
            'received_at' => now(),
            'expiry_date' => $expiryDate,
            'unit_cost' => '10.0000',
            'created_from_type' => 'purchase',
            'created_from_id' => $sourceId,
            'created_from_line_id' => $sourceId,
            'created_by' => $actor->id,
        ]);

        app(StockMovementPostingService::class)->post(
            (int) $product->id,
            (int) $batch->id,
            StockMovement::TYPE_PURCHASE_IN,
            $quantity,
            now(),
            'purchase',
            $sourceId,
            $sourceId,
            (int) $actor->id,
        );

        return $batch->fresh();
    }

    public function test_product_stock_summary_totals_non_expired_batches_without_float_rounding(): void
    {
        Carbon::setTestNow('2026-12-07 12:00:00');
        try {
            [, $owner, $product] = $this->shopAndProduct('5');
            $this->receive($product, $owner, 'LOT-SUM-01', '123456789.123', '2026-12-20', 901);
            $this->receive($product, $owner, 'LOT-SUM-02', '0.456', null, 902);
            $this->receive($product, $owner, 'LOT-SUM-EXPIRED', '50.000', '2026-12-06', 903);

            Sanctum::actingAs($owner, ['app']);

            $this->getJson('/api/v1/inventory/product-stock-summary')
                ->assertOk()
                ->assertJsonPath('data.0.product_id', $product->id)
                ->assertJsonPath('data.0.product_name', 'यूरिया')
                ->assertJsonPath('data.0.available_quantity', '123456789.579')
                ->assertJsonPath('data.0.minimum_stock_qty', 5)
                ->assertJsonPath('data.0.is_active', true);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_product_stock_summary_respects_batch_expiry_and_availability_filters(): void
    {
        Carbon::setTestNow('2026-12-07 12:00:00');
        try {
            [, $owner, $product] = $this->shopAndProduct('5');
            $this->receive($product, $owner, 'LOT-FILTER-ACTIVE', '4.000', '2026-12-20', 951);
            $this->receive($product, $owner, 'LOT-FILTER-EXPIRED', '2.000', '2026-12-06', 952);
            Product::query()->create([
                'name' => 'बिना बैच वाला उत्पाद',
                'unit_id' => $product->unit_id,
                'selling_price' => '100.00',
                'minimum_stock_qty' => '2',
                'expiry_applicable' => true,
            ]);
            Sanctum::actingAs($owner, ['app']);

            $this->getJson('/api/v1/inventory/product-stock-summary?expiry=active&availability=available')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.available_quantity', '4.000')
                ->assertJsonMissing(['product_name' => 'बिना बैच वाला उत्पाद']);

            $this->getJson('/api/v1/inventory/product-stock-summary?expiry=expired&availability=available')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.available_quantity', '2.000');

            $this->getJson('/api/v1/inventory/product-stock-summary?expiry=all&availability=available')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.available_quantity', '6.000');

            $this->getJson('/api/v1/inventory/product-stock-summary?expiry=active&availability=all')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.available_quantity', '4.000');

            $this->getJson('/api/v1/inventory/product-stock-summary?expiry=active&availability=all_products')
                ->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonFragment(['product_name' => 'बिना बैच वाला उत्पाद', 'available_quantity' => '0.000']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_product_stock_summary_can_list_products_with_zero_remaining_quantity(): void
    {
        Carbon::setTestNow('2026-12-07 12:00:00');
        try {
            [, $owner, $zeroProduct] = $this->shopAndProduct('5');
            $this->receive($zeroProduct, $owner, 'LOT-ZERO', '1.000', '2026-12-20', 981);
            DB::table('product_batches')->where('product_id', $zeroProduct->id)->update(['remaining_qty' => '0.000']);

            $positiveProduct = Product::query()->create([
                'name' => 'डीएपी उपलब्ध',
                'unit_id' => $zeroProduct->unit_id,
                'selling_price' => '100.00',
                'minimum_stock_qty' => '0',
                'expiry_applicable' => true,
            ]);
            $noBatchProduct = Product::query()->create([
                'name' => 'बिना बैच वाला उत्पाद',
                'unit_id' => $zeroProduct->unit_id,
                'selling_price' => '80.00',
                'minimum_stock_qty' => '0',
                'expiry_applicable' => true,
            ]);
            $this->receive($positiveProduct, $owner, 'LOT-POSITIVE', '2.000', '2026-12-20', 982);

            Sanctum::actingAs($owner, ['app']);

            $this->getJson('/api/v1/inventory/product-stock-summary?expiry=all&availability=zero')
                ->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonFragment(['product_id' => $zeroProduct->id, 'available_quantity' => '0.000'])
                ->assertJsonFragment(['product_id' => $noBatchProduct->id, 'available_quantity' => '0.000'])
                ->assertJsonMissing(['product_id' => $positiveProduct->id]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_staff_can_read_batches_and_immutable_stock_movements(): void
    {
        Carbon::setTestNow('2026-12-07 12:00:00');

        try {
            [$shop, $owner, $product] = $this->shopAndProduct();
            $this->receive($product, $owner, 'LOT-READ-01', '4.500', '2026-12-20', 501);

            $staff = User::factory()->create([
                'shop_id' => $shop->id,
                'role' => User::ROLE_STAFF,
                'is_active' => true,
            ]);
            Sanctum::actingAs($staff, ['app']);

            $this->getJson('/api/v1/inventory/batches')
                ->assertOk()
                ->assertJsonPath('data.0.product.name', 'यूरिया')
                ->assertJsonPath('data.0.remaining_qty', '4.500');

            $this->getJson('/api/v1/inventory/stock-movements')
                ->assertOk()
                ->assertJsonPath('data.0.movement_type', StockMovement::TYPE_PURCHASE_IN)
                ->assertJsonPath('data.0.quantity', '4.500');

            $this->putJson('/api/v1/inventory/settings', ['default_expiry_alert_days' => 45])
                ->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_owner_can_update_shop_expiry_alert_setting_within_approved_range(): void
    {
        [, $owner] = $this->shopAndProduct();
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/inventory/settings')
            ->assertOk()
            ->assertJsonPath('data.default_expiry_alert_days', 30);

        $this->putJson('/api/v1/inventory/settings', ['default_expiry_alert_days' => 45])
            ->assertOk()
            ->assertJsonPath('data.default_expiry_alert_days', 45);

        $this->putJson('/api/v1/inventory/settings', ['default_expiry_alert_days' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['default_expiry_alert_days']);

        $this->putJson('/api/v1/inventory/settings', ['default_expiry_alert_days' => 3651])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['default_expiry_alert_days']);
    }

    public function test_stock_reconciliation_api_reports_ledger_projection_differences_without_mutating_stock(): void
    {
        [, $owner, $product] = $this->shopAndProduct('0');
        $batch = $this->receive($product, $owner, 'LOT-RECON', '8.000', '2026-12-20', 801);
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/inventory/reconciliation')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.mismatches', 0)
            ->assertJsonPath('data.0.projected_quantity', '8.000')
            ->assertJsonPath('data.0.ledger_quantity', '8.000')
            ->assertJsonPath('data.0.is_reconciled', true);

        DB::table('product_batches')
            ->where('shop_id', $owner->shop_id)
            ->where('id', $batch->id)
            ->update(['remaining_qty' => '7.000']);

        $this->getJson('/api/v1/inventory/reconciliation?mismatches_only=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.mismatches', 1)
            ->assertJsonPath('data.0.projected_quantity', '7.000')
            ->assertJsonPath('data.0.ledger_quantity', '8.000')
            ->assertJsonPath('data.0.difference', '-1.000')
            ->assertJsonPath('data.0.is_reconciled', false);

        $this->assertSame(1, DB::table('stock_movements')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame('7.000', DB::table('product_batches')->where('id', $batch->id)->value('remaining_qty'));
    }

    public function test_product_expiry_override_controls_expiring_batch_filter(): void
    {
        Carbon::setTestNow('2026-12-07 12:00:00');
        try {
            [$shop, $owner, $customProduct] = $this->shopAndProduct('0');
            $customProduct->forceFill(['expiry_alert_days' => 1])->save();

            $defaultProduct = Product::query()->create([
                'name' => 'डीएपी',
                'unit_id' => $customProduct->unit_id,
                'selling_price' => '300.00',
                'minimum_stock_qty' => 0,
                'expiry_applicable' => true,
                'expiry_alert_days' => null,
            ]);

            $this->receive($customProduct, $owner, 'LOT-CUSTOM-WINDOW', '3.000', '2026-12-12', 701);
            $this->receive($defaultProduct, $owner, 'LOT-SHOP-WINDOW', '4.000', '2026-12-12', 702);

            Sanctum::actingAs($owner, ['app']);

            $this->getJson('/api/v1/inventory/alerts/expiry')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.product_name', 'डीएपी')
                ->assertJsonPath('data.0.effective_alert_days', 30);

            $this->getJson('/api/v1/inventory/batches?expiry=expiring')
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.product.name', 'डीएपी');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_low_stock_and_expiry_alert_apis_use_shop_inventory_data(): void
    {
        Carbon::setTestNow('2026-12-07 12:00:00');
        try {
            [, $owner, $product] = $this->shopAndProduct('5');
            $this->receive($product, $owner, 'LOT-LOW', '4.500', '2026-12-08', 601);
            $this->receive($product, $owner, 'LOT-EXPIRED', '2.000', '2026-12-06', 602);

            Sanctum::actingAs($owner, ['app']);

            $this->getJson('/api/v1/inventory/alerts/low-stock')
                ->assertOk()
                ->assertJsonPath('data.0.product_name', 'यूरिया')
                ->assertJsonPath('data.0.available_quantity', '4.500')
                ->assertJsonPath('data.0.minimum_stock_qty', 5);

            $this->getJson('/api/v1/inventory/alerts/expiry')
                ->assertOk()
                ->assertJsonCount(2, 'data')
                ->assertJsonFragment(['status' => 'expired'])
                ->assertJsonFragment(['status' => 'expiring_soon']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
