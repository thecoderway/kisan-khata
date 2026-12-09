<?php

namespace Tests\Feature\Financial;

use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\SalePostingService;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SaleInventoryPostingTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_sale_posts_snapshots_and_deducts_stock_by_fefo_without_changing_discounted_financial_amount(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();

        $earlierExpiry = $this->receiveBatch($product, $owner, 'BATCH-EARLY', '4.000', '2027-01-01', 1001);
        $laterExpiry = $this->receiveBatch($product, $owner, 'BATCH-LATE', '6.000', '2027-02-01', 1002);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '1200.00',
            'Product credit sale',
            'sale-inventory-fefo-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );

        $item = $sale->items()->firstOrFail();

        $this->assertSame($shop->getKey(), (int) $item->shop_id);
        $this->assertSame('यूरिया', $item->product_name);
        $this->assertSame('किलोग्राम', $item->unit_name);
        $this->assertSame('5.000', $item->quantity);
        $this->assertSame('275.50', $item->unit_price);
        $this->assertSame('1377.50', $item->line_total);
        $this->assertSame('1377.50', $sale->fresh()->product_total);
        $this->assertSame('1200.00', $sale->fresh()->amount);
        $this->assertSame('1200.00', CustomerAccount::query()
            ->where('customer_id', $customer->getKey())
            ->firstOrFail()
            ->principal_balance);

        $this->assertSame('0.000', $earlierExpiry->fresh()->remaining_qty);
        $this->assertSame('5.000', $laterExpiry->fresh()->remaining_qty);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $earlierExpiry->getKey(),
            'movement_type' => StockMovement::TYPE_SALE_OUT,
            'quantity' => '4.000',
            'source_type' => 'sale_item',
            'source_id' => $sale->getKey(),
            'source_line_id' => $item->getKey(),
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $laterExpiry->getKey(),
            'movement_type' => StockMovement::TYPE_SALE_OUT,
            'quantity' => '1.000',
            'source_type' => 'sale_item',
            'source_id' => $sale->getKey(),
            'source_line_id' => $item->getKey(),
        ]);
    }

    public function test_insufficient_product_stock_rolls_back_sale_financial_records_and_stock_movements(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'BATCH-LIMITED', '2.000', '2027-01-01', 2001);

        try {
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_PAID,
                CarbonImmutable::parse('2026-11-01'),
                '500.00',
                'Must roll back',
                'sale-inventory-insufficient-001',
                [['product_id' => $product->getKey(), 'quantity' => '3.000']],
            );

            $this->fail('A Sale exceeding available non-expired stock must be rejected.');
        } catch (InsufficientStockException) {
            $this->assertDatabaseCount('sales', 0);
            $this->assertDatabaseCount('sale_items', 0);
            $this->assertDatabaseCount('payments', 0);
            $this->assertDatabaseCount('financial_transactions', 0);
            $this->assertDatabaseCount('ledger_entries', 0);
            $this->assertDatabaseCount('audit_logs', 0);
            $this->assertDatabaseCount('idempotency_keys', 0);
            $this->assertSame('2.000', $batch->fresh()->remaining_qty);
            $this->assertSame(1, StockMovement::query()
                ->where('batch_id', $batch->getKey())
                ->where('movement_type', StockMovement::TYPE_PURCHASE_IN)
                ->count());
            $this->assertSame($shop->getKey(), (int) $batch->shop_id);
        }
    }

    public function test_product_sale_rejects_discounted_amount_above_product_total_and_rolls_back(): void
    {
        [, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'BATCH-PRICE-CHECK', '5.000', '2027-01-01', 3001);

        try {
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_UNPAID,
                CarbonImmutable::parse('2026-11-01'),
                '1400.00',
                'Invalid discounted amount',
                'sale-inventory-price-001',
                [['product_id' => $product->getKey(), 'quantity' => '5.000']],
            );

            $this->fail('The discounted Sale amount cannot exceed the Product total.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertDatabaseCount('sales', 0);
            $this->assertDatabaseCount('sale_items', 0);
            $this->assertDatabaseCount('financial_transactions', 0);
            $this->assertDatabaseCount('ledger_entries', 0);
            $this->assertSame('5.000', $batch->fresh()->remaining_qty);
        }
    }

    /**
     * @return array{Shop, User, Customer, Product}
     */
    private function makeProductSaleContext(): array
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        app(CurrentShop::class)->set($shop);

        $unitId = (int) DB::table('units')
            ->where('shop_id', $shop->getKey())
            ->where('unit_code', 'kg')
            ->value('id');

        $product = Product::query()->create([
            'name' => 'यूरिया',
            'unit_id' => $unitId,
            'selling_price' => '275.50',
            'expiry_applicable' => false,
        ]);

        $customerId = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(),
            'name_original' => 'रामलाल',
            'name_original_language' => 'hi',
            'name_hi' => 'रामलाल',
            'name_en' => 'Ramlal',
            'mobile' => '9876543210',
            'status' => Customer::STATUS_ACTIVE,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customer = Customer::query()->findOrFail($customerId);

        return [$shop, $owner, $customer, $product];
    }

    private function receiveBatch(
        Product $product,
        User $owner,
        string $code,
        string $quantity,
        string $expiryDate,
        int $sourceId,
    ): ProductBatch {
        $batch = ProductBatch::query()->create([
            'product_id' => $product->getKey(),
            'batch_code' => $code,
            'identity_key' => $code,
            'received_at' => now(),
            'expiry_date' => $expiryDate,
            'unit_cost' => '10.0000',
            'created_from_type' => 'purchase',
            'created_from_id' => $sourceId,
            'created_from_line_id' => $sourceId,
            'created_by' => $owner->getKey(),
        ]);

        app(StockMovementPostingService::class)->post(
            (int) $product->getKey(),
            (int) $batch->getKey(),
            StockMovement::TYPE_PURCHASE_IN,
            $quantity,
            now(),
            'purchase',
            $sourceId,
            $sourceId,
            (int) $owner->getKey(),
        );

        return $batch->fresh();
    }
}
