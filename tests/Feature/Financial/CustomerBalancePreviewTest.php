<?php

namespace Tests\Feature\Financial;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\PaymentPostingService;
use App\Modules\Financial\Application\SalePostingService;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerBalancePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_only_preview_calculates_today_without_writing_financial_records(): void
    {
        CarbonImmutable::setTestNow('2026-10-02 12:00:00');

        try {
            [$shop, $owner, $customer] = $this->makeCustomerContext();
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_UNPAID,
                CarbonImmutable::parse('2026-10-01'),
                '1000.00',
                'Read-only preview test',
                'readonly-preview-sale-001',
            );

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
                'effective_from' => '2026-10-01',
                'effective_to' => null,
                'monthly_rate_percent' => '3.00000000',
                'grace_days' => 0,
                'capitalization_enabled' => false,
                'payment_waterfall' => 'PRINCIPAL_FIRST',
                'annual_settlement_month_1' => 3,
                'annual_settlement_day_1' => 30,
                'annual_settlement_month_2' => 10,
                'annual_settlement_day_2' => 30,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
            ]);

            Sanctum::actingAs($owner, ['app']);
            $before = $this->financialRecordCounts($customer);

            $this->getJson('/api/v1/customers/'.$customer->getKey().'/balance-preview')
                ->assertOk()
                ->assertJsonPath('data.as_of_date', '2026-10-02')
                ->assertJsonPath('data.principal_outstanding', '1000.00')
                ->assertJsonPath('data.posted_late_fee_outstanding', '0.00')
                ->assertJsonPath('data.unposted_late_fee_estimate', '1.00')
                ->assertJsonPath('data.total_payable_estimate', '1001.00')
                ->assertJsonPath('data.sales_breakdown.0.sale_date', '2026-10-01')
                ->assertJsonPath('data.sales_breakdown.0.sale_amount', '1000.00')
                ->assertJsonPath('data.sales_breakdown.0.remaining_principal', '1000.00')
                ->assertJsonPath('data.sales_breakdown.0.estimated_late_fee', '1.00')
                ->assertJsonPath('data.sales_breakdown.0.intervals.0.actual_days', 0)
                ->assertJsonPath('data.sales_breakdown.0.intervals.1.actual_days', 1)
                ->assertJsonPath('data.sales_breakdown.0.intervals.0.monthly_rate_percent', '3.00000000')
                ->assertJsonPath('data.sales_breakdown.0.intervals.0.capitalization_enabled', false)
                ->assertJsonPath('data.is_read_only', true);

            $this->assertSame($before, $this->financialRecordCounts($customer));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_read_only_preview_uses_remaining_principal_after_partial_payment_without_database_writes(): void
    {
        CarbonImmutable::setTestNow('2026-10-04 12:00:00');

        try {
            [$shop, $owner, $customer] = $this->makeCustomerContext();
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_UNPAID,
                CarbonImmutable::parse('2026-10-01'),
                '1000.00',
                'Partial payment preview test',
                'readonly-preview-partial-sale-001',
            );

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
                'effective_from' => '2026-10-01',
                'effective_to' => null,
                'monthly_rate_percent' => '3.00000000',
                'grace_days' => 0,
                'capitalization_enabled' => false,
                'payment_waterfall' => 'PRINCIPAL_FIRST',
                'annual_settlement_month_1' => 3,
                'annual_settlement_day_1' => 30,
                'annual_settlement_month_2' => 10,
                'annual_settlement_day_2' => 30,
                'created_by' => $owner->getKey(),
                'created_at' => now(),
            ]);

            app(PaymentPostingService::class)->post(
                $owner,
                $customer,
                '500.00',
                CarbonImmutable::parse('2026-10-03'),
                'CASH',
                null,
                'Partial payment before preview',
                'readonly-preview-partial-payment-001',
            );

            Sanctum::actingAs($owner, ['app']);
            $before = $this->financialRecordCounts($customer);
            $writes = [];
            DB::listen(function (QueryExecuted $query) use (&$writes): void {
                if (preg_match('/^\\s*(insert|update|delete|replace|alter|create|drop|truncate)\\b/i', $query->sql) === 1) {
                    $writes[] = $query->sql;
                }
            });

            $this->getJson('/api/v1/customers/'.$customer->getKey().'/balance-preview')
                ->assertOk()
                ->assertJsonPath('data.as_of_date', '2026-10-04')
                ->assertJsonPath('data.principal_outstanding', '500.00')
                ->assertJsonPath('data.posted_late_fee_outstanding', '1.00')
                ->assertJsonPath('data.unposted_late_fee_estimate', '1.00')
                ->assertJsonPath('data.total_payable_estimate', '502.00')
                ->assertJsonPath('data.is_read_only', true);

            $this->assertSame([], $writes, 'The preview request must execute SELECT queries only.');
            $this->assertSame($before, $this->financialRecordCounts($customer));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_capitalized_preview_uses_the_same_policy_interval_principal_roll_forward_without_writes(): void
    {
        CarbonImmutable::setTestNow('2026-10-11 12:00:00');

        try {
            [$shop, $owner, $customer] = $this->makeCustomerContext();
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                Sale::PAYMENT_CHOICE_UNPAID,
                CarbonImmutable::parse('2026-10-01'),
                '1000.00',
                'Capitalized preview policy-boundary test',
                'readonly-preview-capitalized-sale-001',
            );

            $policyId = DB::table('interest_policies')->insertGetId([
                'shop_id' => $shop->getKey(),
                'policy_code' => 'DEFAULT',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('interest_policy_versions')->insert([
                [
                    'shop_id' => $shop->getKey(),
                    'interest_policy_id' => $policyId,
                    'version_number' => 1,
                    'effective_from' => '2026-10-01',
                    'effective_to' => '2026-10-05',
                    'monthly_rate_percent' => '3.00000000',
                    'grace_days' => 0,
                    'capitalization_enabled' => true,
                    'payment_waterfall' => 'PRINCIPAL_FIRST',
                    'annual_settlement_month_1' => 3,
                    'annual_settlement_day_1' => 30,
                    'annual_settlement_month_2' => 10,
                    'annual_settlement_day_2' => 30,
                    'created_by' => $owner->getKey(),
                    'created_at' => now(),
                ],
                [
                    'shop_id' => $shop->getKey(),
                    'interest_policy_id' => $policyId,
                    'version_number' => 2,
                    'effective_from' => '2026-10-05',
                    'effective_to' => null,
                    'monthly_rate_percent' => '6.00000000',
                    'grace_days' => 0,
                    'capitalization_enabled' => true,
                    'payment_waterfall' => 'PRINCIPAL_FIRST',
                    'annual_settlement_month_1' => 3,
                    'annual_settlement_day_1' => 30,
                    'annual_settlement_month_2' => 10,
                    'annual_settlement_day_2' => 30,
                    'created_by' => $owner->getKey(),
                    'created_at' => now(),
                ],
            ]);

            Sanctum::actingAs($owner, ['app']);
            $before = $this->financialRecordCounts($customer);

            $response = $this->getJson('/api/v1/customers/'.$customer->getKey().'/balance-preview')
                ->assertOk()
                ->assertJsonPath('data.as_of_date', '2026-10-11')
                ->assertJsonPath('data.principal_outstanding', '1000.00')
                ->assertJsonPath('data.is_read_only', true);

            $intervals = $response->json('data.sales_breakdown.0.intervals');
            $this->assertCount(2, $intervals);
            $this->assertSame('1000.00', $intervals[0]['principal_basis']);
            $this->assertSame('3.00000000', $intervals[0]['monthly_rate_percent']);
            $this->assertTrue($intervals[0]['capitalization_enabled']);
            $this->assertSame(
                (string) \Brick\Math\BigDecimal::of('1000.00')
                    ->plus($intervals[0]['estimated_late_fee'])
                    ->toScale(2),
                $intervals[1]['principal_basis'],
            );
            $this->assertSame('6.00000000', $intervals[1]['monthly_rate_percent']);
            $this->assertTrue($intervals[1]['capitalization_enabled']);
            $this->assertSame(
                (string) \Brick\Math\BigDecimal::of($intervals[0]['estimated_late_fee'])
                    ->plus($intervals[1]['estimated_late_fee'])
                    ->toScale(2),
                $response->json('data.unposted_late_fee_estimate'),
            );
            $this->assertSame($before, $this->financialRecordCounts($customer));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_read_only_preview_returns_zero_for_customer_without_sales(): void
    {
        [$shop, $owner, $customer] = $this->makeCustomerContext();
        Sanctum::actingAs($owner, ['app']);
        $before = $this->financialRecordCounts($customer);

        $this->getJson('/api/v1/customers/'.$customer->getKey().'/balance-preview')
            ->assertOk()
            ->assertJsonPath('data.principal_outstanding', '0.00')
            ->assertJsonPath('data.posted_late_fee_outstanding', '0.00')
            ->assertJsonPath('data.unposted_late_fee_estimate', '0.00')
            ->assertJsonPath('data.total_payable_estimate', '0.00')
            ->assertJsonPath('data.is_read_only', true);

        $this->assertSame($before, $this->financialRecordCounts($customer));
    }

    /**
     * @return array{Shop, User, Customer}
     */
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

    /**
     * @return array<string, int>
     */
    private function financialRecordCounts(Customer $customer): array
    {
        $shopId = (int) $customer->shop_id;
        $customerId = (int) $customer->getKey();

        return [
            'ledger_entries' => DB::table('ledger_entries')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'financial_transactions' => DB::table('financial_transactions')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'interest_calculation_runs' => DB::table('interest_calculation_runs')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'interest_calculation_items' => DB::table('interest_calculation_items')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'interest_lots' => DB::table('interest_lots')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'interest_lot_events' => DB::table('interest_lot_events')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'customer_accounts' => DB::table('customer_accounts')->where('shop_id', $shopId)->where('customer_id', $customerId)->count(),
            'audit_logs' => DB::table('audit_logs')->where('shop_id', $shopId)->count(),
        ];
    }
}
