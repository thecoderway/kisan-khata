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

    public function test_staff_can_read_batches_and_immutable_stock_movements(): void
    {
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
