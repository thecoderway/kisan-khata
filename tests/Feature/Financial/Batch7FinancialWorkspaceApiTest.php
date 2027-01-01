<?php

namespace Tests\Feature\Financial;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\InterestCalculationItem;
use App\Models\InterestCalculationRun;
use App\Models\InterestLot;
use App\Models\InterestLotEvent;
use App\Models\InterestSettlementItem;
use App\Models\InterestSettlementRun;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentAllocationItem;
use App\Models\PaymentRevision;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\FinancialAuditService;
use App\Modules\Financial\Application\PaymentPostingService;
use App\Modules\Financial\Application\PaymentReversalService;
use App\Modules\Financial\Application\ReconciliationService;
use App\Modules\Financial\Application\SalePostingService;
use App\Support\AuditRecordWriter;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class Batch7FinancialWorkspaceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_view_all_customer_ledgers_inside_own_shop_but_not_other_shops(): void
    {
        [$shop, $owner, $first] = $this->context();
        $secondId = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(), 'name_original' => 'Second customer',
            'name_original_language' => 'en', 'name_en' => 'Second customer',
            'status' => Customer::STATUS_ACTIVE, 'created_by' => $owner->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        [, , $foreign] = $this->context();

        app(CurrentShop::class)->set($shop);
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $first, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Shop-wide Staff read test', 'batch-7-staff-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $first, '20.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Shop-wide Staff read test', 'batch-7-staff-payment',
        );
        $cashSale = app(SalePostingService::class)->post(
            $owner, $first, 'PAID', CarbonImmutable::parse('2026-11-22'),
            '50.00', 'Shop-wide cash sale display test', 'batch-7-staff-cash-sale',
        );

        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_STAFF, 'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/customers/'.$first->getKey().'/ledger')->assertOk()
            ->assertJsonFragment([
                'sale_id' => $sale->getKey(),
                'sale_payment_choice' => 'UNPAID',
            ]);
        $this->getJson('/api/v1/customers/'.$first->getKey().'/ledger')->assertOk()
            ->assertJsonFragment([
                'sale_id' => $cashSale->getKey(),
                'sale_payment_choice' => 'PAID',
            ]);
        $this->getJson('/api/v1/customers/'.$secondId.'/ledger')->assertOk();
        $this->getJson('/api/v1/customers/'.$foreign->getKey().'/ledger')->assertNotFound();
        $this->getJson('/api/v1/sales')->assertOk()->assertJsonFragment(['sale_number' => $sale->sale_number]);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonFragment(['payment_number' => $payment->payment_number]);
    }

    public function test_customer_ledger_consolidates_one_payment_allocated_across_multiple_sales(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        $firstSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '40.00', 'First FIFO sale', 'batch-8a-first-sale',
        );
        $secondSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-21'),
            '60.00', 'Second FIFO sale', 'batch-8a-second-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '70.00', CarbonImmutable::parse('2026-11-22'),
            'CASH', null, 'Payment across two sales', 'batch-8a-multi-sale-payment',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger')->assertOk();
        $paymentRows = collect($response->json('data'))
            ->where('payment_id', $payment->getKey())
            ->values();

        $this->assertCount(1, $paymentRows);
        $this->assertSame('70.00', $paymentRows->first()['credit']);
        $this->assertSame('0.00', $paymentRows->first()['debit']);
        $this->assertEqualsCanonicalizing(
            [$firstSale->getKey(), $secondSale->getKey()],
            $paymentRows->first()['sale_ids'],
        );
        $this->assertCount(2, $paymentRows->first()['ledger_entry_ids']);
        $this->assertSame('PAYMENT', $paymentRows->first()['entry_kind']);
        $this->assertSame('70.00', $paymentRows->first()['principal_credit']);
        $this->assertSame(3, $response->json('meta.total'));
    }

    public function test_customer_ledger_consolidates_interest_and_capitalization_by_calculation_date(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        DB::table('interest_policy_versions')->where('shop_id', $shop->getKey())->update([
            'monthly_rate_percent' => '3.00000000',
            'grace_days' => 0,
            'capitalization_enabled' => true,
        ]);

        $firstSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-01'),
            '100.00', 'First interest sale', 'batch-consolidated-interest-first',
        );
        $secondSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-02'),
            '200.00', 'Second interest sale', 'batch-consolidated-interest-second',
        );

        app(PaymentPostingService::class)->post(
            $owner, $customer, '1.00', CarbonImmutable::parse('2026-11-30'),
            'CASH', null, 'Trigger consolidated interest calculation',
            'batch-consolidated-interest-trigger',
        );

        Sanctum::actingAs($owner, ['app']);
        $response = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger')->assertOk();
        $interestRows = collect($response->json('data'))->where('entry_kind', 'INTEREST')->values();
        $capitalizationRows = collect($response->json('data'))->where('entry_kind', 'CAPITALIZATION')->values();

        $this->assertCount(1, $interestRows);
        $this->assertCount(1, $capitalizationRows);
        $this->assertSame(2, $interestRows->first()['sale_count']);
        $this->assertCount(2, $interestRows->first()['sale_breakdown']);
        $this->assertEqualsCanonicalizing(
            [$firstSale->getKey(), $secondSale->getKey()],
            array_column($interestRows->first()['sale_breakdown'], 'sale_id'),
        );
        $this->assertSame(2, $capitalizationRows->first()['sale_count']);
        $this->assertSame('INTEREST', $interestRows->first()['component']);
        $this->assertSame('MIXED', $capitalizationRows->first()['component']);
        $this->assertSame($interestRows->first()['debit'], $capitalizationRows->first()['debit']);
        $this->assertSame($interestRows->first()['debit'], $capitalizationRows->first()['credit']);
        $this->assertEqualsCanonicalizing(
            [$firstSale->getKey(), $secondSale->getKey()],
            $interestRows->first()['sale_ids'],
        );
        $this->assertEqualsCanonicalizing(
            [$firstSale->getKey(), $secondSale->getKey()],
            $capitalizationRows->first()['sale_ids'],
        );
        $this->assertDatabaseCount('interest_calculation_items', 2);
        $this->assertDatabaseCount('ledger_entries', 9);
    }

    public function test_first_party_web_session_can_use_stateful_financial_api(): void
    {
        [$shop, $owner] = $this->context();
        $this->actingAs($owner)
            ->withHeader('Origin', 'http://localhost')
            ->getJson('/api/v1/sales')
            ->assertOk();
    }

    public function test_staff_can_post_sales_and_payments_through_versioned_api(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_STAFF, 'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->getKey(),
            'payment_choice' => 'UNPAID',
            'sale_date' => '2026-11-20',
            'amount' => '100.00',
            'description' => 'Staff API sale',
        ], ['Idempotency-Key' => 'batch-7-staff-api-sale'])
            ->assertCreated()->assertJsonPath('data.amount', '100.00');

        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->getKey(),
            'payment_date' => '2026-11-21',
            'amount' => '25.00',
            'payment_method' => 'CASH',
        ], ['Idempotency-Key' => 'batch-7-staff-api-payment'])
            ->assertCreated()->assertJsonPath('data.amount', '25.00');
    }

    public function test_only_owner_can_revise_a_posted_sale_through_api(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Original description', 'batch-7-owner-revision-sale',
        );
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_STAFF, 'is_active' => true,
        ]);

        Sanctum::actingAs($staff, ['app']);
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Unauthorized revision', 'reason' => 'Attempt by Staff',
        ], ['Idempotency-Key' => 'batch-7-staff-sale-revision'])->assertForbidden();

        Sanctum::actingAs($owner, ['app']);
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Owner revised description', 'reason' => 'Correcting the sale note',
        ], ['Idempotency-Key' => 'batch-7-owner-sale-revision'])
            ->assertCreated()->assertJsonPath('data.new_values.description', 'Owner revised description');

        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->getKey(), 'action' => 'financial.sale_revised',
            'entity_type' => 'sale_revision',
        ]);
    }

    public function test_sale_revision_validation_and_audit_api_preserve_revision_details(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Original description', 'batch-6b-validation-sale',
        );

        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Whitespace reason should fail', 'reason' => '   ',
        ], ['Idempotency-Key' => 'batch-6b-whitespace-reason'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Invalid reason type should fail', 'reason' => ['not', 'a', 'string'],
        ], ['Idempotency-Key' => 'batch-6b-invalid-reason-type'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Original description', 'reason' => 'No actual change',
        ], ['Idempotency-Key' => 'batch-6b-unchanged-description'])
            ->assertStatus(409);

        $revision = $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Corrected description', 'reason' => 'Correcting the original entry',
        ], ['Idempotency-Key' => 'batch-6b-audit-api'])
            ->assertCreated()
            ->assertJsonPath('data.old_values.description', 'Original description')
            ->assertJsonPath('data.new_values.description', 'Corrected description')
            ->assertJsonPath('data.correction_reason', 'Correcting the original entry')
            ->json('data');

        $audit = $this->getJson('/api/v1/financial-audit?action=financial.sale_revised')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'financial.sale_revised')
            ->assertJsonPath('data.0.entity_type', 'sale_revision')
            ->assertJsonPath('data.0.entity_id', $revision['id'])
            ->assertJsonPath('data.0.user.id', $owner->getKey())
            ->assertJsonPath('data.0.reason', 'Correcting the original entry')
            ->assertJsonPath('data.0.old_values.description', 'Original description')
            ->assertJsonPath('data.0.new_values.description', 'Corrected description');

        $this->assertNotEmpty($audit->json('data.0.created_at'));
    }

    public function test_manager_inactive_owner_and_foreign_shop_cannot_revise_sales(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Protected sale', 'batch-6b-authorization-sale',
        );

        $manager = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_MANAGER, 'is_active' => true,
        ]);
        Sanctum::actingAs($manager, ['app']);
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Manager edit', 'reason' => 'Manager is not authorized',
        ], ['Idempotency-Key' => 'batch-6b-manager-revision'])->assertForbidden();

        DB::table('users')->where('id', $owner->getKey())->update(['is_active' => false]);
        $owner->refresh();
        Sanctum::actingAs($owner, ['app']);
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => 'Inactive Owner edit', 'reason' => 'Inactive Owner is not authorized',
        ], ['Idempotency-Key' => 'batch-6b-inactive-owner-revision'])->assertForbidden();

        DB::table('users')->where('id', $owner->getKey())->update(['is_active' => true]);
        $owner->refresh();

        [$foreignShop, $foreignOwner, $foreignCustomer] = $this->context();
        $this->createPolicy($foreignShop, $foreignOwner);
        $foreignSale = app(SalePostingService::class)->post(
            $foreignOwner, $foreignCustomer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '75.00', 'Foreign shop sale', 'batch-6b-foreign-sale',
        );

        Sanctum::actingAs($owner, ['app']);
        $this->postJson('/api/v1/sales/'.$foreignSale->getKey().'/revision', [
            'description' => 'Cross-shop edit', 'reason' => 'Cross-shop access must fail',
        ], ['Idempotency-Key' => 'batch-6b-foreign-revision'])->assertNotFound();
        $this->getJson('/api/v1/sales/'.$foreignSale->getKey())->assertNotFound();
    }

    public function test_owner_can_create_effective_dated_shop_policy_and_audit_event(): void
    {
        [$shop, $owner] = $this->context();
        $this->createPolicy($shop, $owner);
        Sanctum::actingAs($owner, ['app']);

        $effectiveFrom = now()->addDays(5)->toDateString();
        $this->postJson('/api/v1/interest-policy', [
            'effective_from' => $effectiveFrom,
            'reason' => 'Owner approved updated shop policy',
            'monthly_rate_percent' => '1.25000000',
            'grace_days' => 30,
            'capitalization_enabled' => false,
            'payment_waterfall' => 'PRINCIPAL_FIRST',
            'annual_settlement_month_1' => 3,
            'annual_settlement_day_1' => 30,
            'annual_settlement_month_2' => 10,
            'annual_settlement_day_2' => 30,
        ])->assertCreated()->assertJsonPath('data.version_number', 2);

        $this->assertDatabaseHas('interest_policy_versions', [
            'shop_id' => $shop->getKey(), 'version_number' => 1, 'effective_to' => $effectiveFrom,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->getKey(), 'user_id' => $owner->getKey(),
            'action' => 'financial.shop_interest_policy_updated',
        ]);
    }

    public function test_owner_can_configure_first_shop_policy_for_legacy_shop_without_policy_row(): void
    {
        [$shop, $owner] = $this->context();
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/interest-policy')
            ->assertOk()
            ->assertExactJson(['data' => []]);

        $effectiveFrom = now()->toDateString();
        $this->postJson('/api/v1/interest-policy', [
            'effective_from' => $effectiveFrom,
            'reason' => 'Initial policy setup for legacy shop',
            'monthly_rate_percent' => '1.50000000',
            'grace_days' => 30,
            'capitalization_enabled' => false,
            'payment_waterfall' => 'PRINCIPAL_FIRST',
            'annual_settlement_month_1' => 3,
            'annual_settlement_day_1' => 30,
            'annual_settlement_month_2' => 10,
            'annual_settlement_day_2' => 30,
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.version_number', 1);

        $this->assertDatabaseHas('interest_policies', [
            'shop_id' => $shop->getKey(),
            'policy_code' => 'DEFAULT',
        ]);
        $this->assertDatabaseHas('interest_policy_versions', [
            'shop_id' => $shop->getKey(),
            'version_number' => 1,
            'effective_from' => $effectiveFrom,
            'monthly_rate_percent' => '1.50000000',
        ]);

        $this->getJson('/api/v1/interest-policy')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_staff_cannot_change_interest_policy_or_view_financial_audit(): void
    {
        [$shop, $owner] = $this->context();
        $this->createPolicy($shop, $owner);
        Sanctum::actingAs($owner, ['app']);
        $this->getJson('/api/v1/financial-audit?per_page=10')
            ->assertOk()->assertJsonPath('meta.per_page', 10);
        $this->getJson('/api/v1/financial-audit?per_page=15')->assertUnprocessable();

        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_STAFF, 'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/interest-policy')->assertForbidden();
        $this->postJson('/api/v1/interest-policy', [])->assertForbidden();
        $this->getJson('/api/v1/financial-audit')->assertForbidden();
    }

    public function test_interest_history_exposes_trigger_payment_reversal_and_replacement_status(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-01'),
            '100.00', 'History payment context sale', 'history-payment-context-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '25.00', CarbonImmutable::parse('2026-11-25'),
            'CASH', null, 'History payment context trigger', 'history-payment-context-payment',
        );

        app(PaymentReversalService::class)->correct(
            $owner,
            $customer,
            $payment,
            'Correct the recorded amount',
            'history-payment-context-correction',
            ['amount' => '20.00', 'payment_method' => 'CASH'],
        );

        Sanctum::actingAs($owner, ['app']);

        $index = $this->getJson('/api/v1/customers/'.$customer->getKey().'/interest-history')->assertOk();
        $originalRun = collect($index->json('data'))->firstWhere('payment.id', $payment->getKey());

        $this->assertNotNull($originalRun);
        $this->assertSame('REPLACED', $originalRun['payment']['status']);
        $this->assertSame('NORMAL', $originalRun['payment']['payment_type']);
        $this->assertNotNull($originalRun['payment']['reversal']['id']);
        $this->assertNotNull($originalRun['payment']['replacement']['id']);

        $detail = $this->getJson(
            '/api/v1/customers/'.$customer->getKey().'/interest-history/'.$originalRun['id'],
        )->assertOk();

        $this->assertSame('REPLACED', $detail->json('data.payment.status'));
        $this->assertSame($payment->getKey(), $detail->json('data.payment.id'));
        $this->assertNotNull($detail->json('data.payment.reversal.id'));
        $this->assertNotNull($detail->json('data.payment.replacement.id'));
    }

    public function test_interest_calculation_history_api_is_owner_only_for_index_and_show(): void
    {
        [$shop, $owner, $customer] = $this->context();

        Sanctum::actingAs($owner, ['app']);
        $this->getJson('/api/v1/customers/'.$customer->getKey().'/interest-history')
            ->assertOk();

        foreach ([User::ROLE_MANAGER, User::ROLE_STAFF] as $role) {
            $actor = User::factory()->create([
                'shop_id' => $shop->getKey(), 'role' => $role, 'is_active' => true,
            ]);
            Sanctum::actingAs($actor, ['app']);

            $this->getJson('/api/v1/customers/'.$customer->getKey().'/interest-history')
                ->assertForbidden();
            $this->getJson('/api/v1/customers/'.$customer->getKey().'/interest-history/999999')
                ->assertForbidden();
        }

        DB::table('users')->where('id', $owner->getKey())->update(['is_active' => false]);
        $owner->refresh();
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/customers/'.$customer->getKey().'/interest-history')
            ->assertForbidden();
        $this->getJson('/api/v1/customers/'.$customer->getKey().'/interest-history/999999')
            ->assertForbidden();
    }

    public function test_owner_projection_repair_requires_reason_and_writes_audit_in_same_operation(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        Sanctum::actingAs($owner, ['app']);

        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-01'),
            '100.00', 'Batch 7 repair test', 'batch-7-repair-test',
        );
        DB::table('customer_accounts')->where('shop_id', $shop->getKey())
            ->where('customer_id', $customer->getKey())
            ->update(['principal_balance' => '90.00', 'total_payable' => '90.00']);

        $this->postJson('/api/v1/reconciliation/customers/'.$customer->getKey().'/repair', [])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->postJson('/api/v1/reconciliation/customers/'.$customer->getKey().'/repair', [
            'reason' => 'Repair verified projection mismatch',
        ])->assertOk()->assertJsonPath('data.consistent', true);

        $this->assertDatabaseHas('customer_accounts', [
            'shop_id' => $shop->getKey(), 'customer_id' => $customer->getKey(),
            'principal_balance' => '100.00', 'total_payable' => '100.00',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->getKey(), 'user_id' => $owner->getKey(),
            'action' => 'financial.customer_projection_repaired',
            'entity_type' => 'customer_projection', 'entity_id' => $customer->getKey(),
            'reason' => 'Repair verified projection mismatch',
        ]);
    }

    public function test_projection_repair_rolls_back_projection_and_audit_when_audit_callback_fails(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-01'),
            '100.00', 'Repair rollback test', 'batch-8-5-repair-rollback',
        );

        DB::table('customer_accounts')->where('shop_id', $shop->getKey())
            ->where('customer_id', $customer->getKey())
            ->update(['principal_balance' => '90.00', 'total_payable' => '90.00']);

        try {
            app(ReconciliationService::class)->repairAndReconcile(
                $customer,
                function (array $before, array $after) use ($owner, $customer): void {
                    app(AuditRecordWriter::class)->createAuditLog([
                        'user_id' => $owner->getKey(),
                        'action' => 'financial.customer_projection_repaired',
                        'entity_type' => 'customer_projection',
                        'entity_id' => $customer->getKey(),
                        'reason' => 'Rollback audit failure regression',
                        'old_values' => ['consistent' => $before['consistent']],
                        'new_values' => ['consistent' => $after['consistent']],
                        'ip_address' => '127.0.0.1',
                        'user_agent' => 'Batch 8.5 regression',
                    ]);

                    throw new RuntimeException('Simulated audit persistence failure.');
                },
            );

            $this->fail('The simulated audit failure should abort the repair transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit persistence failure.', $exception->getMessage());
        }

        $this->assertDatabaseHas('customer_accounts', [
            'shop_id' => $shop->getKey(),
            'customer_id' => $customer->getKey(),
            'principal_balance' => '90.00',
            'total_payable' => '90.00',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'shop_id' => $shop->getKey(),
            'action' => 'financial.customer_projection_repaired',
            'entity_type' => 'customer_projection',
            'entity_id' => $customer->getKey(),
            'reason' => 'Rollback audit failure regression',
        ]);
    }

    public function test_only_owner_can_repair_reconciliation_and_foreign_shop_customer_is_hidden(): void
    {
        [$shop, $owner, $customer] = $this->context();
        [, , $foreignCustomer] = $this->context();
        app(CurrentShop::class)->set($shop);

        $manager = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_MANAGER, 'is_active' => true,
        ]);
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_STAFF, 'is_active' => true,
        ]);
        $url = '/api/v1/reconciliation/customers/'.$customer->getKey().'/repair';
        $payload = ['reason' => 'Authorization regression coverage'];

        Sanctum::actingAs($manager, ['app']);
        $this->postJson($url, $payload)->assertForbidden();

        Sanctum::actingAs($staff, ['app']);
        $this->postJson($url, $payload)->assertForbidden();

        Sanctum::actingAs($owner, ['app']);
        $this->postJson('/api/v1/reconciliation/customers/'.$foreignCustomer->getKey().'/repair', $payload)
            ->assertNotFound();
    }

    public function test_shop_policy_rejects_impossible_annual_settlement_dates_but_accepts_february_29(): void
    {
        [$shop, $owner] = $this->context();
        $this->createPolicy($shop, $owner);
        Sanctum::actingAs($owner, ['app']);

        $payload = [
            'effective_from' => now()->addDays(5)->toDateString(),
            'reason' => 'Owner approved calendar validation',
            'monthly_rate_percent' => '1.25000000',
            'grace_days' => 30,
            'capitalization_enabled' => false,
            'payment_waterfall' => 'PRINCIPAL_FIRST',
            'annual_settlement_month_1' => 4,
            'annual_settlement_day_1' => 31,
            'annual_settlement_month_2' => 10,
            'annual_settlement_day_2' => 30,
        ];

        $this->postJson('/api/v1/interest-policy', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('annual_settlement_day_1');

        $payload['annual_settlement_month_1'] = 2;
        $payload['annual_settlement_day_1'] = 29;

        $this->postJson('/api/v1/interest-policy', $payload)
            ->assertCreated()
            ->assertJsonPath('data.annual_settlement_month_1', 2)
            ->assertJsonPath('data.annual_settlement_day_1', 29);
    }

    public function test_sales_and_payments_listings_support_server_side_search_filters_and_page_sizes(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        Sanctum::actingAs($owner, ['app']);

        for ($index = 1; $index <= 11; $index++) {
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                'UNPAID',
                CarbonImmutable::parse('2026-11-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT)),
                '100.00',
                'Searchable financial listing sale '.$index,
                'financial-ui-sale-'.$index,
            );
        }

        $firstPage = $this->getJson('/api/v1/sales?per_page=10&page=1')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 11);
        $this->assertCount(10, $firstPage->json('data'));

        $secondPage = $this->getJson('/api/v1/sales?per_page=10&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2);
        $this->assertCount(1, $secondPage->json('data'));

        $this->getJson('/api/v1/sales?q=Batch%20Seven%20Customer&per_page=20')
            ->assertOk()
            ->assertJsonPath('meta.total', 11);

        $this->getJson('/api/v1/sales?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/sales?page=0')->assertUnprocessable();

        // API middleware clears the request-scoped tenant context after each request.
        // Restore the explicit shop context before invoking the posting service directly.
        app(CurrentShop::class)->set($shop);

        app(PaymentPostingService::class)->post(
            $owner,
            $customer,
            '25.00',
            CarbonImmutable::parse('2026-11-25'),
            'UPI',
            'FIN-SEARCH-REF',
            'Searchable payment listing',
            'financial-ui-payment-search',
        );

        $this->getJson('/api/v1/payments?q=FIN-SEARCH-REF&payment_method=UPI&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonFragment(['reference_number' => 'FIN-SEARCH-REF']);
    }

    public function test_customer_directory_modes_separate_transaction_policy_and_financial_history_visibility(): void
    {
        [$shop, $owner, $active] = $this->context();
        $this->createPolicy($shop, $owner);
        app(CurrentShop::class)->set($shop);

        $inactiveId = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(), 'name_original' => 'Inactive history customer',
            'name_original_language' => 'en', 'name_en' => 'Inactive history customer',
            'status' => Customer::STATUS_ACTIVE, 'created_by' => $owner->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $deletedId = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(), 'name_original' => 'Deleted legacy customer',
            'name_original_language' => 'en', 'name_en' => 'Deleted legacy customer',
            'status' => Customer::STATUS_ACTIVE, 'created_by' => $owner->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        app(SalePostingService::class)->post(
            $owner, Customer::query()->findOrFail($inactiveId), 'UNPAID',
            CarbonImmutable::parse('2026-11-20'), '100.00', 'Inactive history',
            'customer-visibility-inactive-sale',
        );
        DB::table('customers')->where('id', $inactiveId)->update(['status' => Customer::STATUS_INACTIVE]);
        app(SalePostingService::class)->post(
            $owner, Customer::query()->findOrFail($deletedId), 'UNPAID',
            CarbonImmutable::parse('2026-11-21'), '75.00', 'Deleted legacy history',
            'customer-visibility-deleted-sale',
        );
        DB::table('customers')->where('id', $deletedId)->update(['deleted_at' => now()]);

        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/customers?status=active')
            ->assertOk()
            ->assertJsonFragment(['id' => $active->getKey()])
            ->assertJsonMissing(['id' => $inactiveId])
            ->assertJsonMissing(['id' => $deletedId]);

        $this->getJson('/api/v1/customers?status=all')
            ->assertOk()
            ->assertJsonFragment(['id' => $active->getKey()])
            ->assertJsonFragment(['id' => $inactiveId])
            ->assertJsonMissing(['id' => $deletedId]);

        $this->getJson('/api/v1/customers?status=financial-history')
            ->assertOk()
            ->assertJsonFragment(['id' => $inactiveId])
            ->assertJsonFragment(['id' => $deletedId])
            ->assertJsonMissing(['id' => $active->getKey()]);

        $this->getJson('/api/v1/customers?status=deleted')
            ->assertOk()
            ->assertJsonFragment(['id' => $deletedId]);
    }

    public function test_staff_cannot_browse_soft_deleted_customer_directory_but_can_read_legacy_ledger(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Legacy deleted customer ledger', 'customer-visibility-deleted-ledger',
        );
        DB::table('customers')->where('id', $customer->getKey())->update(['deleted_at' => now()]);

        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_STAFF, 'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/customers?status=deleted')->assertForbidden();
        $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger')->assertOk();
    }

    public function test_posted_sales_and_payments_keep_soft_deleted_customer_identity(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Historical customer relationship', 'customer-visibility-history-sale',
        );
        app(PaymentPostingService::class)->post(
            $owner, $customer, '25.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Historical customer relationship', 'customer-visibility-history-payment',
        );
        DB::table('customers')->where('id', $customer->getKey())->update(['deleted_at' => now()]);

        Sanctum::actingAs($owner, ['app']);

        $sales = $this->getJson('/api/v1/sales')->assertOk();
        $sales->assertJsonPath('data.0.customer.name_original', $customer->name_original);
        $this->assertNotNull($sales->json('data.0.customer.deleted_at'));

        $payments = $this->getJson('/api/v1/payments')->assertOk();
        $payments->assertJsonPath('data.0.customer.name_original', $customer->name_original);
        $this->assertNotNull($payments->json('data.0.customer.deleted_at'));
    }

    public function test_inactive_customer_cannot_be_used_for_new_sale_or_payment(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Existing balance before deactivation', 'customer-visibility-inactive-existing-sale',
        );
        DB::table('customers')->where('id', $customer->getKey())
            ->update(['status' => Customer::STATUS_INACTIVE]);

        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->getKey(),
            'payment_choice' => 'UNPAID',
            'sale_date' => '2026-11-22',
            'amount' => '10.00',
        ], ['Idempotency-Key' => 'customer-visibility-rejected-sale'])->assertStatus(409);

        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->getKey(),
            'payment_date' => '2026-11-22',
            'amount' => '10.00',
            'payment_method' => 'CASH',
        ], ['Idempotency-Key' => 'customer-visibility-rejected-payment'])->assertStatus(409);
    }

    public function test_sale_details_api_returns_financial_lifecycle_relations(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Sale details lifecycle test', 'batch-6a-sale-details-posting',
        );
        app(PaymentPostingService::class)->post(
            $owner, $customer, '25.00', CarbonImmutable::parse('2026-11-21'),
            'UPI', 'BATCH-6A-DETAILS-REF', 'Partial payment for details test',
            'batch-6a-sale-details-payment',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/sales/'.$sale->getKey())
            ->assertOk()
            ->assertJsonPath('data.id', $sale->getKey())
            ->assertJsonPath('data.sale_number', $sale->sale_number)
            ->assertJsonPath('data.customer.id', $customer->getKey())
            ->assertJsonPath('data.payment_status', 'PARTIALLY_PAID')
            ->assertJsonPath('data.financial_transaction.transaction_type', 'SALE_POSTING');

        $this->assertNotEmpty($response->json('data.ledger_entries'));
        $this->assertNotEmpty($response->json('data.allocation_items'));
        $this->assertSame('BATCH-6A-DETAILS-REF', $response->json('data.allocation_items.0.payment.reference_number'));
    }

    public function test_sale_details_are_available_to_shop_roles_and_foreign_shop_sales_are_hidden(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Shop-scoped sale details', 'batch-6a-role-sale-details',
        );

        [$foreignShop, $foreignOwner, $foreignCustomer] = $this->context();
        $this->createPolicy($foreignShop, $foreignOwner);
        $foreignSale = app(SalePostingService::class)->post(
            $foreignOwner, $foreignCustomer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '75.00', 'Foreign shop sale details', 'batch-6a-foreign-sale-details',
        );

        foreach ([User::ROLE_OWNER, User::ROLE_MANAGER, User::ROLE_STAFF] as $role) {
            $actor = $role === User::ROLE_OWNER ? $owner : User::factory()->create([
                'shop_id' => $shop->getKey(), 'role' => $role, 'is_active' => true,
            ]);
            Sanctum::actingAs($actor, ['app']);
            $this->getJson('/api/v1/sales/'.$sale->getKey())->assertOk()
                ->assertJsonPath('data.id', $sale->getKey());
        }

        Sanctum::actingAs($owner, ['app']);
        $this->getJson('/api/v1/sales/'.$foreignSale->getKey())->assertNotFound();
    }

    public function test_bulk_eloquent_mutations_are_blocked_for_payment_lifecycle_records(): void
    {
        $this->context();
        $models = [
            Payment::class,
            PaymentRevision::class,
            PaymentAllocation::class,
            PaymentAllocationItem::class,
            LedgerEntry::class,
            InterestLotEvent::class,
            FinancialTransaction::class,
            InterestCalculationRun::class,
            InterestCalculationItem::class,
            InterestLot::class,
            InterestSettlementRun::class,
            InterestSettlementItem::class,
        ];

        foreach ($models as $modelClass) {
            $mutations = [
                'insert' => fn () => $modelClass::query()->insert([]),
                'insertOrIgnore' => fn () => $modelClass::query()->insertOrIgnore([]),
                'update' => fn () => $modelClass::query()->update([]),
                'delete' => fn () => $modelClass::query()->delete(),
                'upsert' => fn () => $modelClass::query()->upsert([], ['id']),
                'increment' => fn () => $modelClass::query()->increment('id'),
                'decrement' => fn () => $modelClass::query()->decrement('id'),
                'incrementEach' => fn () => $modelClass::query()->incrementEach(['id' => 1]),
                'decrementEach' => fn () => $modelClass::query()->decrementEach(['id' => 1]),
                'updateOrInsert' => fn () => $modelClass::query()->updateOrInsert([], []),
                'touch' => fn () => $modelClass::query()->touch('created_at'),
                'truncate' => fn () => $modelClass::query()->truncate(),
            ];

            foreach ($mutations as $operation => $mutation) {
                try {
                    $mutation();
                    $this->fail($modelClass.' must reject bulk '.$operation.'.');
                } catch (LogicException $exception) {
                    $this->assertStringContainsString('Bulk Eloquent mutations are disabled', $exception->getMessage());
                }
            }
        }
    }

    public function test_payment_reversal_rolls_back_all_financial_records_when_audit_write_fails(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Payment reversal rollback Sale', 'batch-7b-rollback-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '25.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Payment reversal rollback', 'batch-7b-rollback-payment',
        );
        $counts = [
            'payments' => DB::table('payments')->count(),
            'payment_allocations' => DB::table('payment_allocations')->count(),
            'payment_allocation_items' => DB::table('payment_allocation_items')->count(),
            'ledger_entries' => DB::table('ledger_entries')->count(),
            'payment_revisions' => DB::table('payment_revisions')->count(),
            'financial_transactions' => DB::table('financial_transactions')->count(),
            'idempotency_keys' => DB::table('idempotency_keys')->count(),
        ];

        $audit = Mockery::mock(FinancialAuditService::class);
        $audit->shouldReceive('recordTransaction')->once()
            ->andThrow(new RuntimeException('Simulated Payment reversal audit failure.'));
        $this->app->instance(FinancialAuditService::class, $audit);

        try {
            app(PaymentReversalService::class)->correct(
                $owner, $customer, $payment, 'Rollback audit regression', 'batch-7b-rollback-correction',
            );
            $this->fail('A failed audit write must roll back the entire Payment reversal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated Payment reversal audit failure.', $exception->getMessage());
        }

        foreach ($counts as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), $table.' must roll back with the reversal.');
        }
        $this->assertDatabaseHas('payments', ['id' => $payment->getKey(), 'payment_type' => 'NORMAL']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'financial.payment_reversed']);
    }

    public function test_payment_reversal_service_rejects_inactive_owner_and_later_payment_dependency(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Payment correction guard Sale', 'batch-7b-guard-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '20.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Payment correction guard', 'batch-7b-guard-payment',
        );

        DB::table('users')->where('id', $owner->getKey())->update(['is_active' => false]);
        $owner->refresh();
        try {
            app(PaymentReversalService::class)->correct(
                $owner, $customer, $payment, 'Inactive Owner must be denied', 'batch-7b-inactive-owner',
            );
            $this->fail('An inactive Owner must not reverse a Payment.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('payment_revisions', 0);
        }

        DB::table('users')->where('id', $owner->getKey())->update(['is_active' => true]);
        $owner->refresh();
        app(PaymentPostingService::class)->post(
            $owner, $customer, '10.00', CarbonImmutable::parse('2026-11-22'),
            'CASH', null, 'Later Payment dependency', 'batch-7b-later-payment',
        );

        try {
            app(PaymentReversalService::class)->correct(
                $owner, $customer, $payment, 'Later Payment dependency', 'batch-7b-later-dependency',
            );
            $this->fail('A Payment must not be reversed after a later normal Payment.');
        } catch (ConflictHttpException) {
            $this->assertDatabaseCount('payment_revisions', 0);
            $this->assertDatabaseCount('payments', 2);
        }
    }

    public function test_completed_annual_interest_settlement_blocks_historical_payment_reversal(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Settlement restriction Sale', 'batch-7b-settlement-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '20.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Settlement restriction Payment', 'batch-7b-settlement-payment',
        );

        $transaction = DB::table('financial_transactions')->where('id', $payment->financial_transaction_id)->first();
        $policyVersionId = DB::table('interest_policy_versions')
            ->where('shop_id', $shop->getKey())->value('id');
        DB::table('interest_settlement_runs')->insert([
            'shop_id' => $shop->getKey(),
            'customer_id' => $customer->getKey(),
            'settlement_date' => '2026-11-30',
            'cutoff_date_exclusive' => '2026-11-30',
            'shop_policy_version_id' => $policyVersionId,
            'status' => 'COMPLETED',
            'idempotency_key_id' => $transaction->idempotency_key_id,
            'started_at' => now(),
            'completed_at' => now(),
            'created_at' => now(),
        ]);

        try {
            app(PaymentReversalService::class)->correct(
                $owner, $customer, $payment, 'Historical settlement restriction', 'batch-7b-settlement-reversal',
            );
            $this->fail('A completed annual settlement must block reversal of an earlier Payment.');
        } catch (ConflictHttpException $exception) {
            $this->assertStringContainsString('annual interest settlement', $exception->getMessage());
            $this->assertDatabaseCount('payment_revisions', 0);
            $this->assertDatabaseCount('payments', 1);
        }
    }

    public function test_payment_reversal_idempotency_replays_and_rejects_changed_payload(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Payment idempotency Sale', 'batch-7b-idempotency-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '20.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Payment idempotency', 'batch-7b-idempotency-payment',
        );
        $service = app(PaymentReversalService::class);

        $first = $service->correct(
            $owner, $customer, $payment, 'Idempotent correction', 'batch-7b-reversal-idempotency',
        );
        $replayed = $service->correct(
            $owner, $customer, $payment, 'Idempotent correction', 'batch-7b-reversal-idempotency',
        );

        $this->assertSame($first['reversal']->getKey(), $replayed['reversal']->getKey());
        $this->assertNull($first['replacement']);
        $this->assertNull($replayed['replacement']);
        $this->assertDatabaseCount('payment_revisions', 1);
        $this->assertDatabaseCount('payments', 2);

        try {
            $service->correct(
                $owner, $customer, $payment, 'Different correction payload', 'batch-7b-reversal-idempotency',
            );
            $this->fail('Reusing a Payment correction key with a changed payload must conflict.');
        } catch (ConflictHttpException) {
            $this->assertDatabaseCount('payment_revisions', 1);
            $this->assertDatabaseCount('payments', 2);
        }
    }

    public function test_payment_listing_exposes_correction_count_for_reversal_button_visibility(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Payment correction visibility sale', 'batch-7-payment-reversal-visibility-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '25.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Payment correction visibility', 'batch-7-payment-reversal-visibility',
        );

        app(PaymentReversalService::class)->correct(
            $owner, $customer, $payment, 'Duplicate payment entry', 'batch-7-payment-reversal-visibility-correction',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/payments')->assertOk();
        $original = collect($response->json('data'))->firstWhere('id', $payment->getKey());

        $this->assertSame(1, $original['revisions_count']);
    }

    public function test_payment_details_api_returns_allocation_ledger_transaction_and_correction_history(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        $sale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Payment details linked Sale', 'batch-7a-payment-details-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '25.00', CarbonImmutable::parse('2026-11-21'),
            'UPI', 'BATCH-7A-DETAILS-REF', 'Payment details lifecycle test',
            'batch-7a-payment-details-posting',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/payments/'.$payment->getKey())
            ->assertOk()
            ->assertJsonPath('data.id', $payment->getKey())
            ->assertJsonPath('data.payment_number', $payment->payment_number)
            ->assertJsonPath('data.customer.id', $customer->getKey())
            ->assertJsonPath('data.reference_number', 'BATCH-7A-DETAILS-REF')
            ->assertJsonPath('data.financial_transaction.transaction_type', 'PAYMENT_POSTING')
            ->assertJsonPath('data.allocation.allocation_type', 'NORMAL_FIFO')
            ->assertJsonPath('data.allocation.total_allocated', '25.00')
            ->assertJsonPath('data.allocation.items.0.sale.sale_number', $sale->sale_number);

        $this->assertNotEmpty($response->json('data.ledger_entries'));
        $this->assertSame('PRINCIPAL', $response->json('data.allocation.items.0.component_type'));

        $this->postJson('/api/v1/customers/'.$customer->getKey().'/payments/'.$payment->getKey().'/correction', [
            'reason' => 'Correcting the received payment entry',
            'replacement' => [
                'amount' => '25.00',
                'payment_method' => 'UPI',
                'reference_number' => 'BATCH-7A-REPLACEMENT-REF',
                'description' => 'Replacement payment for detail history',
            ],
        ], ['Idempotency-Key' => 'batch-7a-payment-details-correction'])
            ->assertCreated();

        $corrected = $this->getJson('/api/v1/payments/'.$payment->getKey())
            ->assertOk()
            ->assertJsonPath('data.revisions.0.revision_type', 'REVERSAL')
            ->assertJsonPath('data.revisions.0.correction_reason', 'Correcting the received payment entry')
            ->assertJsonPath('data.revisions.1.revision_type', 'REPLACEMENT');

        $this->assertNotEmpty($corrected->json('data.revisions.0.reversal_payment.payment_number'));
        $this->assertNotEmpty($corrected->json('data.revisions.1.replacement_payment.payment_number'));

        $reversalId = $corrected->json('data.revisions.0.reversal_payment.id');
        $replacementId = $corrected->json('data.revisions.1.replacement_payment.id');

        $this->getJson('/api/v1/payments/'.$reversalId)
            ->assertOk()
            ->assertJsonPath('data.reversed_payment.payment_number', $payment->payment_number);
        $this->getJson('/api/v1/payments/'.$replacementId)
            ->assertOk()
            ->assertJsonPath('data.replacement_for_payment.payment_number', $payment->payment_number);
    }

    public function test_payment_details_are_available_to_shop_roles_and_foreign_shop_payments_are_hidden(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Shop-scoped Payment details Sale', 'batch-7a-role-payment-sale',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '20.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Shop-scoped Payment details', 'batch-7a-role-payment-details',
        );

        [$foreignShop, $foreignOwner, $foreignCustomer] = $this->context();
        $this->createPolicy($foreignShop, $foreignOwner);
        app(SalePostingService::class)->post(
            $foreignOwner, $foreignCustomer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '75.00', 'Foreign Shop Payment details Sale', 'batch-7a-foreign-payment-sale',
        );
        $foreignPayment = app(PaymentPostingService::class)->post(
            $foreignOwner, $foreignCustomer, '15.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Foreign Shop Payment details', 'batch-7a-foreign-payment-details',
        );

        foreach ([User::ROLE_OWNER, User::ROLE_MANAGER, User::ROLE_STAFF] as $role) {
            $actor = $role === User::ROLE_OWNER ? $owner : User::factory()->create([
                'shop_id' => $shop->getKey(), 'role' => $role, 'is_active' => true,
            ]);
            Sanctum::actingAs($actor, ['app']);
            $this->getJson('/api/v1/payments/'.$payment->getKey())->assertOk()
                ->assertJsonPath('data.id', $payment->getKey());
        }

        Sanctum::actingAs($owner, ['app']);
        $this->getJson('/api/v1/payments/'.$foreignPayment->getKey())->assertNotFound();
    }

    public function test_customer_ledger_date_boundaries_are_inclusive_and_opening_balance_carries_forward(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Before selected date', 'batch-8b-before-date',
        );
        $selectedSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-21'),
            '50.00', 'On selected date', 'batch-8b-on-date',
        );
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-22'),
            '25.00', 'After selected date', 'batch-8b-after-date',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger?from=2026-11-21&to=2026-11-21')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.opening_balance.principal', '100.00')
            ->assertJsonPath('data.0.sale_id', $selectedSale->getKey())
            ->assertJsonPath('data.0.principal_balance', '150.00');

        $this->assertSame('0.00', $response->json('meta.opening_balance.interest'));
    }

    public function test_customer_ledger_pagination_carries_forward_balance_between_pages(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        for ($day = 1; $day <= 11; $day++) {
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                'UNPAID',
                CarbonImmutable::parse('2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT)),
                '10.00',
                'Pagination sale '.$day,
                'batch-8b-pagination-'.$day,
            );
        }

        Sanctum::actingAs($owner, ['app']);

        $firstPage = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger?per_page=10&page=1')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.last_page', 2);

        $secondPage = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger?per_page=10&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.opening_balance.principal', '100.00')
            ->assertJsonPath('data.0.principal_balance', '110.00');

        $this->assertSame('0.00', $firstPage->json('meta.opening_balance.principal'));
        $this->assertSame('100.00', $firstPage->json('data.9.principal_balance'));
    }

    public function test_customer_ledger_database_pagination_keeps_multi_allocation_payments_as_one_row(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        for ($day = 1; $day <= 9; $day++) {
            app(SalePostingService::class)->post(
                $owner,
                $customer,
                'UNPAID',
                CarbonImmutable::parse('2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT)),
                '10.00',
                'Grouped pagination sale '.$day,
                'batch-8b-grouped-pagination-sale-'.$day,
            );
        }

        $payment = app(PaymentPostingService::class)->post(
            $owner,
            $customer,
            '15.00',
            CarbonImmutable::parse('2026-11-10'),
            'CASH',
            null,
            'Payment spanning multiple sale allocations',
            'batch-8b-grouped-pagination-payment',
        );
        $lastSale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            'UNPAID',
            CarbonImmutable::parse('2026-11-11'),
            '10.00',
            'Sale after page boundary',
            'batch-8b-grouped-pagination-last-sale',
        );

        Sanctum::actingAs($owner, ['app']);
        DB::enableQueryLog();
        DB::flushQueryLog();

        $firstPage = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger?per_page=10&page=1')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 11)
            ->assertJsonPath('meta.last_page', 2);

        $groupPaginationQuery = collect(DB::getQueryLog())->first(function (array $query): bool {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'group by') && str_contains($sql, 'limit 10 offset 0');
        });

        $this->assertNotNull($groupPaginationQuery, 'The grouped ledger query must apply LIMIT/OFFSET in MySQL.');

        $paymentRows = collect($firstPage->json('data'))->where('payment_id', $payment->getKey())->values();
        $this->assertCount(1, $paymentRows);
        $this->assertCount(2, $paymentRows->first()['ledger_entry_ids']);
        $this->assertSame('15.00', $paymentRows->first()['credit']);

        $secondPage = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger?per_page=10&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sale_id', $lastSale->getKey())
            ->assertJsonPath('meta.opening_balance.principal', '75.00')
            ->assertJsonPath('data.0.principal_balance', '85.00');

        DB::disableQueryLog();
    }

    public function test_customer_ledger_same_day_entries_use_sequence_then_ledger_id_order(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        $firstSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '20.00', 'First same-day sale', 'batch-8b-same-day-first',
        );
        $secondSale = app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '30.00', 'Second same-day sale', 'batch-8b-same-day-second',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger')
            ->assertOk();

        $this->assertSame(
            [$firstSale->getKey(), $secondSale->getKey()],
            collect($response->json('data'))->pluck('sale_id')->all(),
        );
        $this->assertSame(
            ['20.00', '50.00'],
            collect($response->json('data'))->pluck('principal_balance')->all(),
        );
    }

    public function test_customer_ledger_running_balance_reconciles_sales_and_consolidated_payment(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Opening sale', 'batch-8b-running-sale-one',
        );
        $payment = app(PaymentPostingService::class)->post(
            $owner, $customer, '30.00', CarbonImmutable::parse('2026-11-21'),
            'CASH', null, 'Partial payment', 'batch-8b-running-payment',
        );
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-22'),
            '50.00', 'Later sale', 'batch-8b-running-sale-two',
        );

        Sanctum::actingAs($owner, ['app']);

        $response = $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $rows = collect($response->json('data'));
        $paymentRow = $rows->firstWhere('payment_id', $payment->getKey());

        $this->assertSame(['100.00', '70.00', '120.00'], $rows->pluck('total_balance')->all());
        $this->assertSame('30.00', $paymentRow['credit']);
        $this->assertSame('70.00', $paymentRow['principal_balance']);
    }

    public function test_empty_customer_ledger_date_range_uses_balance_before_range_not_future_balance(): void
    {
        [$shop, $owner, $customer] = $this->context();
        $this->createPolicy($shop, $owner);

        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-20'),
            '100.00', 'Before empty date range', 'batch-8b-empty-range-before',
        );
        app(SalePostingService::class)->post(
            $owner, $customer, 'UNPAID', CarbonImmutable::parse('2026-11-30'),
            '50.00', 'After empty date range', 'batch-8b-empty-range-after',
        );

        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/customers/'.$customer->getKey().'/ledger?from=2026-11-25&to=2026-11-25')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.opening_balance.principal', '100.00')
            ->assertJsonPath('meta.opening_balance.total', '100.00');
    }

    private function context(): array
    {
        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(), 'role' => User::ROLE_OWNER, 'is_active' => true,
        ]);
        app(CurrentShop::class)->set($shop);
        $id = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(), 'name_original' => 'Batch Seven Customer',
            'name_original_language' => 'en', 'name_en' => 'Batch Seven Customer',
            'status' => Customer::STATUS_ACTIVE, 'created_by' => $owner->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$shop, $owner, Customer::query()->findOrFail($id)];
    }

    private function createPolicy(Shop $shop, User $owner): void
    {
        $policyId = DB::table('interest_policies')->insertGetId([
            'shop_id' => $shop->getKey(), 'policy_code' => 'DEFAULT',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('interest_policy_versions')->insert([
            'shop_id' => $shop->getKey(), 'interest_policy_id' => $policyId,
            'version_number' => 1, 'effective_from' => '2026-01-01', 'effective_to' => null,
            'monthly_rate_percent' => '0.00000000', 'grace_days' => 30,
            'capitalization_enabled' => false, 'payment_waterfall' => 'PRINCIPAL_FIRST',
            'annual_settlement_month_1' => 3, 'annual_settlement_day_1' => 30,
            'annual_settlement_month_2' => 10, 'annual_settlement_day_2' => 30,
            'created_by' => $owner->getKey(), 'created_at' => now(),
        ]);
    }
}
