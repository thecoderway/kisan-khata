<?php

namespace Tests\Feature\Auth;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\PaymentPostingService;
use App\Modules\Financial\Application\PaymentReversalService;
use App\Modules\Auth\Application\DashboardBusinessOverview;
use App\Modules\Financial\Application\SalePostingService;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardFinancialSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_current_shop_financial_balances_without_leaking_other_shops(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $customerId = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(),
            'name_original' => 'Dashboard Customer',
            'name_original_language' => 'en',
            'name_en' => 'Dashboard Customer',
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('customer_accounts')->insert([
            'shop_id' => $shop->getKey(),
            'customer_id' => $customerId,
            'principal_balance' => '1250.00',
            'interest_balance' => '175.50',
            'total_payable' => '1425.50',
            'projection_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherShop = Shop::factory()->create();
        $otherOwner = User::factory()->create([
            'shop_id' => $otherShop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        $otherCustomerId = DB::table('customers')->insertGetId([
            'shop_id' => $otherShop->getKey(),
            'name_original' => 'Other Shop Customer',
            'name_original_language' => 'en',
            'name_en' => 'Other Shop Customer',
            'status' => 'active',
            'created_by' => $otherOwner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('customer_accounts')->insert([
            'shop_id' => $otherShop->getKey(),
            'customer_id' => $otherCustomerId,
            'principal_balance' => '99000.00',
            'interest_balance' => '8800.00',
            'total_payable' => '107800.00',
            'projection_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('dashboard-balance-summary', false)
            ->assertSee('ग्राहकों से कुल बाकी')
            ->assertSee('मूलधन बाकी')
            ->assertSee('जोड़ी गई लेट फीस बाकी')
            ->assertSee('₹1,250.00')
            ->assertSee('₹175.50')
            ->assertSee('₹1,425.50')
            ->assertDontSee('₹99,000.00')
            ->assertDontSee('₹8,800.00');
    }

    public function test_monthly_deposits_include_sale_day_auto_and_normal_payments_less_reversals_for_current_shop(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 12:00:00'));

        try {
            [$shop, $owner, $customer] = $this->makeCustomerContext();
            $this->createPolicy($shop, $owner);

            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_PAID,
                CarbonImmutable::parse('2026-12-10'),
                '100.00',
                'Paid sale',
                'dashboard-paid-sale',
            );

            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_UNPAID,
                CarbonImmutable::parse('2026-12-11'),
                '200.00',
                'Credit sale',
                'dashboard-credit-sale',
            );

            $normalPayment = app(PaymentPostingService::class)->post(
                $owner,
                $customer,
                '50.00',
                CarbonImmutable::parse('2026-12-12'),
                'CASH',
                null,
                'Normal receipt',
                'dashboard-normal-payment',
            );

            app(PaymentReversalService::class)->correct(
                $owner,
                $customer,
                $normalPayment,
                'Reverse test receipt',
                'dashboard-normal-reversal',
            );

            $otherShop = Shop::factory()->create();
            $otherOwner = User::factory()->create([
                'shop_id' => $otherShop->getKey(),
                'role' => User::ROLE_OWNER,
                'is_active' => true,
            ]);
            app(CurrentShop::class)->set($otherShop);
            $otherCustomerId = DB::table('customers')->insertGetId([
                'shop_id' => $otherShop->getKey(),
                'name_original' => 'Other Shop Customer',
                'name_original_language' => 'en',
                'name_en' => 'Other Shop Customer',
                'status' => 'active',
                'created_by' => $otherOwner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $otherCustomer = Customer::query()->findOrFail($otherCustomerId);
            $this->createPolicy($otherShop, $otherOwner);
            app(SalePostingService::class)->post(
                $otherOwner,
                $otherCustomer,
                Sale::PAYMENT_CHOICE_PAID,
                CarbonImmutable::parse('2026-12-15'),
                '900.00',
                'Other shop paid sale',
                'dashboard-other-shop-sale',
            );

            app(CurrentShop::class)->set($shop);
            $response = $this->actingAs($owner)->get(route('dashboard'));

            $response->assertOk()
                ->assertSee('₹100.00')
                ->assertDontSee('₹900.00')
                ->assertSee('इस महीने का काम')
                ->assertSee('01-12-2026 से 27-12-2026 तक का हिसाब')
                ->assertSee('इस महीने की कुल बिक्री')
                ->assertSee('इस महीने की कुल माल वापसी')
                ->assertSee('इस महीने कुल पैसा मिला')
                ->assertSee('₹300.00')
                ->assertSee('₹200.00')
                ->assertSee('नकद बिक्री')
                ->assertSee('पुराने बकाये की वसूली')
                ->assertSee('₹100.00');
            $this->assertSame(Payment::TYPE_SALE_DAY_AUTO, DB::table('payments')
                ->where('shop_id', $shop->getKey())
                ->where('customer_id', $customer->getKey())
                ->where('payment_type', Payment::TYPE_SALE_DAY_AUTO)
                ->value('payment_type'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_daily_dashboard_metrics_use_shop_timezone_and_include_both_receipt_types(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-31 19:00:00', 'UTC'));

        try {
            [$shop, $owner, $customer] = $this->makeCustomerContext();
            $shop->forceFill(['timezone' => 'Asia/Kolkata'])->save();
            $this->createPolicy($shop, $owner);

            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_PAID,
                CarbonImmutable::parse('2027-01-01'),
                '75.00',
                'Today paid sale',
                'dashboard-today-paid-sale',
            );

            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_UNPAID,
                CarbonImmutable::parse('2027-01-01'),
                '125.00',
                'Today credit sale',
                'dashboard-today-credit-sale',
            );

            app(PaymentPostingService::class)->post(
                $owner,
                $customer,
                '40.00',
                CarbonImmutable::parse('2027-01-01'),
                'CASH',
                null,
                'Today normal receipt',
                'dashboard-today-normal-payment',
            );

            $response = $this->actingAs($owner)->get(route('dashboard'));

            $response->assertOk()
                ->assertSee('आज का काम')
                ->assertSee('01-01-2027')
                ->assertSee('आज की कुल बिक्री')
                ->assertSee('नकद बिक्री')
                ->assertSee('उधार बिक्री')
                ->assertSee('₹75.00')
                ->assertSee('₹125.00')
                ->assertSee('आज की कुल माल वापसी')
                ->assertSee('नकद वापस')
                ->assertSee('खाते में जमा')
                ->assertSee('आज कुल पैसा मिला')
                ->assertSee('बिक्री के साथ नगद जमा')
                ->assertSee('पुराने बकाये की वसूली')
                ->assertSee('₹75.00')
                ->assertSee('₹40.00')
                ->assertDontSee('ग्राहक को नकद लौटाया')
                ->assertSee('₹200.00')
                ->assertSee('₹115.00');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_dashboard_shows_current_shop_debtors_in_priority_order(): void
    {
        [$shop, $owner, $customer] = $this->makeCustomerContext();

        DB::table('customer_accounts')->insert([
            'shop_id' => $shop->getKey(),
            'customer_id' => $customer->getKey(),
            'principal_balance' => '850.00',
            'interest_balance' => '25.00',
            'total_payable' => '875.00',
            'projection_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('दुकान पर ध्यान दें')
            ->assertSee('बकाया वाले ग्राहक')
            ->assertSee('रामलाल')
            ->assertSee('₹875.00')
            ->assertSee('1 ग्राहकों से पैसा लेना बाकी')
            ->assertSee('माल की स्थिति')
            ->assertSee('सभी ग्राहक देखें')
            ->assertSee('पूरा स्टॉक देखें');
    }

    public function test_dashboard_shows_low_stock_zero_stock_and_expiry_alerts_using_shop_rules(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 12:00:00', 'Asia/Kolkata'));

        try {
            [$shop, $owner] = $this->makeCustomerContext();
            $shop->forceFill(['timezone' => 'Asia/Kolkata'])->save();

            $unitId = (int) DB::table('units')
                ->where('shop_id', $shop->getKey())
                ->where('unit_code', 'kg')
                ->value('id');

            $lowStockProduct = Product::query()->create([
                'name' => 'यूरिया कम स्टॉक',
                'unit_id' => $unitId,
                'selling_price' => '275.50',
                'minimum_stock_qty' => 5,
                'expiry_applicable' => true,
            ]);
            $this->receiveDashboardBatch($lowStockProduct, $owner, 'DASH-LOW', '4.000', '2026-12-30', 9101);

            foreach ([2 => '3.000', 3 => '4.000', 4 => '5.000'] as $number => $quantity) {
                $product = Product::query()->create([
                    'name' => 'Low Stock '.$number,
                    'unit_id' => $unitId,
                    'selling_price' => '100.00',
                    'minimum_stock_qty' => 5,
                    'expiry_applicable' => false,
                ]);
                $this->receiveDashboardBatch($product, $owner, 'DASH-LOW-'.$number, $quantity, '2027-06-30', 9200 + $number);
            }

            Product::query()->create([
                'name' => 'खत्म स्टॉक उत्पाद',
                'unit_id' => $unitId,
                'selling_price' => '100.00',
                'minimum_stock_qty' => 2,
                'expiry_applicable' => false,
            ]);

            foreach ([2, 3, 4] as $number) {
                Product::query()->create([
                    'name' => 'Out of Stock '.$number,
                    'unit_id' => $unitId,
                    'selling_price' => '100.00',
                    'minimum_stock_qty' => 2,
                    'expiry_applicable' => false,
                ]);
            }

            $expiredProduct = Product::query()->create([
                'name' => 'पुराना बैच उत्पाद',
                'unit_id' => $unitId,
                'selling_price' => '150.00',
                'minimum_stock_qty' => 0,
                'expiry_applicable' => true,
            ]);
            $this->receiveDashboardBatch($expiredProduct, $owner, 'DASH-EXPIRED', '2.000', '2026-12-26', 9102);

            foreach ([2, 3, 4] as $number) {
                $product = Product::query()->create([
                    'name' => 'Expired Batch Product '.$number,
                    'unit_id' => $unitId,
                    'selling_price' => '150.00',
                    'minimum_stock_qty' => 0,
                    'expiry_applicable' => true,
                ]);
                $this->receiveDashboardBatch($product, $owner, 'DASH-EXPIRED-'.$number, '1.000', '2026-12-'.(27 - $number), 9300 + $number);
            }

            $response = $this->actingAs($owner)->get(route('dashboard'));

            $response->assertOk()
                ->assertSee('कम स्टॉक')
                ->assertSee('स्टॉक खत्म')
                ->assertSee('Expiry Alert')
                ->assertSee('यूरिया कम स्टॉक')
                ->assertSee('खत्म स्टॉक उत्पाद')
                ->assertSee('पुराना बैच उत्पाद')
                ->assertSee('समय निकल गया')
                ->assertSee('और 1 उत्पाद देखें')
                ->assertSee('Low Stock 2')
                ->assertSee('Out of Stock 2')
                ->assertSee('1', false)
                ->assertSee('2', false);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_dashboard_expands_expiry_alert_batches_after_the_first_three(): void
    {
        [$shop, $owner] = $this->makeCustomerContext();
        $shop->forceFill(['timezone' => 'Asia/Kolkata'])->save();

        $expiryBatches = collect();

        foreach ([1, 2, 3, 4] as $number) {
            $expiryBatches->push((object) [
                'product_id' => $number,
                'product_name' => 'Expiry Product '.$number,
                'unit_name' => 'kg',
                'batch_code' => 'EXP-'.$number,
                'expiry_date' => '2026-12-'.(20 + $number),
                'remaining_qty' => '2.000',
                'expiry_status' => 'expired',
            ]);
        }

        $overview = [
            'debtor_count' => 0,
            'top_debtors' => collect(),
            'low_stock_count' => 0,
            'out_of_stock_count' => 0,
            'low_stock_products' => collect(),
            'out_of_stock_products' => collect(),
            'expiry_batch_count' => 4,
            'expiry_batches' => $expiryBatches,
        ];

        $businessOverview = \Mockery::mock(DashboardBusinessOverview::class);
        $businessOverview->shouldReceive('forCurrentShop')->once()->andReturn($overview);
        $this->app->instance(DashboardBusinessOverview::class, $businessOverview);

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Expiry Product 1')
            ->assertSee('Expiry Product 3')
            ->assertSee('और 1 बैच देखें')
            ->assertSee('Expiry Product 4');
    }

    private function receiveDashboardBatch(Product $product, User $owner, string $code, string $quantity, string $expiryDate, int $sourceId): void
    {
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
    }

    private function createPolicy(Shop $shop, User $owner): void
    {
        $policyId = DB::table('interest_policies')->insertGetId([
            'shop_id' => $shop->getKey(),
            'policy_code' => 'DEFAULT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('interest_policy_versions')->insert([
            'shop_id' => $shop->getKey(),
            'interest_policy_id' => $policyId,
            'version_number' => 1,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
            'monthly_rate_percent' => '0.00000000',
            'grace_days' => 30,
            'capitalization_enabled' => false,
            'payment_waterfall' => 'PRINCIPAL_FIRST',
            'annual_settlement_month_1' => 3,
            'annual_settlement_day_1' => 30,
            'annual_settlement_month_2' => 10,
            'annual_settlement_day_2' => 30,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
        ]);
    }

    /** @return array{Shop, User, Customer} */
    private function makeCustomerContext(): array
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($shop);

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

        return [$shop, $owner, Customer::query()->findOrFail($customerId)];
    }
}
