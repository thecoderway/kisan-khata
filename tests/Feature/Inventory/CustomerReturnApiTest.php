<?php

namespace Tests\Feature\Inventory;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\ReconciliationService;
use App\Modules\Financial\Application\SalePostingService;
use App\Modules\Financial\Application\SaleRevisionService;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockLedgerReconciliationService;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class CustomerReturnApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_post_credit_adjustment_return_and_restore_saleable_stock(): void
    {
        [$shop, $owner, $customer, $product, $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);

        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')
            ->assertOk()
            ->assertJsonPath('data.return_enabled', true)
            ->assertJsonPath('data.remaining_return_amount', '1000.00')
            ->assertJsonPath('data.credit_adjustment_available', '1000.00')
            ->assertJsonPath('data.items.0.returnable_quantity', '5.000');

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-owner-001',
        ])->assertCreated()
            ->assertJsonPath('data.return_amount', '200.00')
            ->assertJsonPath('data.cash_refund_amount', '0.00')
            ->assertJsonPath('data.credit_adjustment_amount', '200.00')
            ->assertJsonPath('data.status', 'POSTED');

        $this->assertSame('1.000', $batch->fresh()->remaining_qty);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $batch->getKey(),
            'movement_type' => StockMovement::TYPE_CUSTOMER_RETURN_IN,
            'quantity' => '1.000',
            'source_type' => 'customer_return',
            'source_line_id' => $saleItem->getKey(),
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'shop_id' => $shop->getKey(),
            'customer_id' => $customer->getKey(),
            'sale_id' => $sale->getKey(),
            'entry_kind' => 'CUSTOMER_RETURN',
            'debit_amount' => '0.00',
            'credit_amount' => '200.00',
        ]);
        $this->assertDatabaseHas('customer_return_settlements', [
            'shop_id' => $shop->getKey(),
            'settlement_type' => 'CREDIT_ADJUSTMENT',
            'amount' => '200.00',
        ]);
    }

    public function test_financial_and_stock_reconciliation_validate_customer_return_posting(): void
    {
        [$shop, $owner, $customer, , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-reconciliation-001',
        ])->assertCreated();

        app(CurrentShop::class)->set($shop);

        $financial = app(ReconciliationService::class)->reconcileCustomer($customer);
        $this->assertTrue($financial['consistent'], json_encode($financial['discrepancies']));

        $stock = app(StockLedgerReconciliationService::class)->inspect(true);
        $this->assertCount(0, $stock, json_encode($stock->all()));

        DB::table('customer_return_settlements')
            ->where('shop_id', $shop->getKey())
            ->where('settlement_type', 'CREDIT_ADJUSTMENT')
            ->update(['amount' => '199.99']);

        $afterTampering = app(ReconciliationService::class)->reconcileCustomer($customer);
        $this->assertFalse($afterTampering['consistent']);
        $this->assertContains('customer_return_settlement_mismatch', array_column($afterTampering['discrepancies'], 'type'));
    }

    public function test_same_idempotency_key_and_payload_does_not_post_a_second_return(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $payload = $this->returnPayload($saleItem, $batch);
        $headers = ['Idempotency-Key' => 'customer-return-idempotent-001'];

        $first = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, $headers)
            ->assertCreated();
        $second = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, $headers)
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, DB::table('customer_returns')->where('sale_id', $sale->getKey())->count());
        $this->assertSame('1.000', $batch->fresh()->remaining_qty);
    }

    public function test_staff_can_view_sale_but_cannot_read_return_eligibility_or_post_a_return(): void
    {
        [$shop, , , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/sales/'.$sale->getKey())->assertOk();
        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')->assertForbidden();
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-staff-001',
        ])->assertForbidden();

        $this->assertDatabaseCount('customer_returns', 0);
        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
    }

    public function test_return_amount_cannot_exceed_sale_balance_and_failed_posting_is_atomic(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $payload = $this->returnPayload($saleItem, $batch);
        $payload['return_amount'] = '1001.00';
        $payload['credit_adjustment_amount'] = '1001.00';

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, [
            'Idempotency-Key' => 'customer-return-limit-001',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('customer_returns', 0);
        $this->assertDatabaseCount('customer_return_items', 0);
        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
    }

    public function test_owner_can_browse_return_register_open_detail_and_view_immutable_posting_history(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);

        $posted = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-register-001',
        ])->assertCreated();

        $returnId = $posted->json('data.id');

        $this->getJson('/api/v1/customer-returns?sale_id='.$sale->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $returnId)
            ->assertJsonPath('data.0.sale.id', $sale->getKey());

        $this->getJson('/api/v1/customer-returns/'.$returnId)
            ->assertOk()
            ->assertJsonPath('data.id', $returnId)
            ->assertJsonPath('data.items.0.product_name', 'यूरिया')
            ->assertJsonPath('data.items.0.dispositions.0.disposition', 'SALEABLE')
            ->assertJsonPath('data.items.0.dispositions.0.quantity', '1.000')
            ->assertJsonPath('data.settlements.0.type', 'CREDIT_ADJUSTMENT');

        $this->getJson('/api/v1/customer-returns/'.$returnId.'/history')
            ->assertOk()
            ->assertJsonPath('data.events.0.event', 'POSTED')
            ->assertJsonPath('data.events.0.actor.id', $owner->getKey());
    }

    public function test_staff_can_view_return_register_and_detail_but_cannot_view_eligibility_or_post(): void
    {
        [$shop, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $posted = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-staff-read-001',
        ])->assertCreated();
        $returnId = $posted->json('data.id');

        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/customer-returns')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/customer-returns/'.$returnId)->assertOk();
        $this->getJson('/api/v1/customer-returns/'.$returnId.'/history')->assertOk();
        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')->assertForbidden();
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-staff-read-002',
        ])->assertForbidden();
    }

    public function test_partial_returns_reduce_the_remaining_quantity_and_amount_without_over_returning(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-partial-001',
        ])->assertCreated();

        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')
            ->assertOk()
            ->assertJsonPath('data.remaining_return_amount', '800.00')
            ->assertJsonPath('data.items.0.returnable_quantity', '4.000');

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-partial-002',
        ])->assertCreated();

        $this->assertSame(2, DB::table('customer_returns')->where('sale_id', $sale->getKey())->count());
        $this->assertSame('2.000', $batch->fresh()->remaining_qty);
        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')
            ->assertOk()
            ->assertJsonPath('data.remaining_return_amount', '600.00')
            ->assertJsonPath('data.items.0.returnable_quantity', '3.000');
    }

    public function test_sale_revision_is_blocked_after_a_customer_return_is_posted(): void
    {
        [$shop, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-revision-lock-001',
        ])->assertCreated();

        app(CurrentShop::class)->set($shop);
        $this->expectException(ConflictHttpException::class);
        app(SaleRevisionService::class)->reviseDescription(
            $owner,
            $sale,
            'बदला हुआ विवरण',
            'Customer return already posted',
            'customer-return-revision-lock-002',
        );
    }

    public function test_paid_sale_cash_refund_is_allocated_only_to_its_sale_day_payment(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext(Sale::PAYMENT_CHOICE_PAID);
        Sanctum::actingAs($owner, ['app']);
        $payload = $this->returnPayload($saleItem, $batch);
        $payload['cash_refund_amount'] = '200.00';
        $payload['credit_adjustment_amount'] = '0.00';

        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')
            ->assertOk()
            ->assertJsonPath('data.cash_refund_available', '1000.00');

        $posted = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, [
            'Idempotency-Key' => 'customer-return-paid-cash-001',
        ])->assertCreated()
            ->assertJsonPath('data.cash_refund_amount', '200.00')
            ->assertJsonPath('data.credit_adjustment_amount', '0.00');

        $paymentId = DB::table('payments')
            ->where('source_sale_id', $sale->getKey())
            ->where('payment_type', 'SALE_DAY_AUTO')
            ->value('id');

        $this->assertDatabaseHas('customer_return_refund_allocations', [
            'shop_id' => $sale->shop_id,
            'sale_id' => $sale->getKey(),
            'customer_return_id' => $posted->json('data.id'),
            'payment_id' => $paymentId,
            'payment_allocation_item_id' => null,
            'amount' => '200.00',
        ]);
        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')
            ->assertOk()
            ->assertJsonPath('data.cash_refund_available', '800.00');
    }


    public function test_cash_movement_register_lists_cash_refunds_as_cash_out_without_duplicating_payment_receipts(): void
    {
        [$shop, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext(Sale::PAYMENT_CHOICE_PAID);
        Sanctum::actingAs($owner, ['app']);
        $payload = $this->returnPayload($saleItem, $batch);
        $returnDate = CarbonImmutable::now($shop->timezone)->toDateString();
        $payload['return_date'] = $returnDate;
        $payload['return_amount'] = '200.00';
        $payload['cash_refund_amount'] = '200.00';
        $payload['credit_adjustment_amount'] = '0.00';

        $posted = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, [
            'Idempotency-Key' => 'cash-movement-return-001',
        ])->assertCreated();

        $this->getJson('/api/v1/registers/cash-movements?from='.$returnDate.'&to='.$returnDate)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('summary.cash_in', '0.00')
            ->assertJsonPath('summary.cash_out', '200.00')
            ->assertJsonPath('summary.net_cash_movement', '-200.00')
            ->assertJsonPath('data.0.direction', 'CASH_OUT')
            ->assertJsonPath('data.0.source_type', 'CUSTOMER_RETURN')
            ->assertJsonPath('data.0.reference_number', $posted->json('data.return_number'))
            ->assertJsonPath('data.0.sale_number', $sale->sale_number)
            ->assertJsonPath('data.0.amount', '200.00');

        $this->getJson('/api/v1/registers/payments')
            ->assertOk()
            ->assertJsonMissing(['payment_number' => $posted->json('data.return_number')]);

        $saleDate = CarbonImmutable::parse($sale->getRawOriginal('sale_date'))->toDateString();
        $this->getJson('/api/v1/registers/cash-movements?from='.$saleDate.'&to='.$saleDate)
            ->assertOk()
            ->assertJsonPath('summary.cash_in', '1000.00')
            ->assertJsonPath('summary.cash_out', '0.00')
            ->assertJsonPath('data.0.source_type', 'PAYMENT');

        $this->assertDatabaseHas('customer_return_settlements', [
            'shop_id' => $shop->getKey(),
            'customer_return_id' => $posted->json('data.id'),
            'settlement_type' => 'CASH_REFUND',
            'amount' => '200.00',
        ]);
    }

    public function test_credit_adjustment_is_not_reported_as_cash_out(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext(Sale::PAYMENT_CHOICE_UNPAID);
        Sanctum::actingAs($owner, ['app']);
        $payload = $this->returnPayload($saleItem, $batch);
        $returnDate = CarbonImmutable::now('Asia/Kolkata')->toDateString();
        $payload['return_date'] = $returnDate;
        $payload['return_amount'] = '200.00';
        $payload['cash_refund_amount'] = '0.00';
        $payload['credit_adjustment_amount'] = '200.00';

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, [
            'Idempotency-Key' => 'cash-movement-credit-001',
        ])->assertCreated();

        $this->getJson('/api/v1/registers/cash-movements?from='.$returnDate.'&to='.$returnDate)
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('summary.cash_out', '0.00');
    }

    public function test_split_saleable_and_damaged_dispositions_only_restore_saleable_stock(): void
    {
        [$shop, , , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs(User::query()->where('shop_id', $shop->getKey())->where('role', User::ROLE_OWNER)->firstOrFail(), ['app']);
        $payload = $this->returnPayload($saleItem, $batch);
        $payload['items'][0]['dispositions'] = [
            ['batch_id' => $batch->getKey(), 'disposition' => 'SALEABLE', 'quantity' => '0.400'],
            ['batch_id' => $batch->getKey(), 'disposition' => 'DAMAGED', 'quantity' => '0.600'],
        ];

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, [
            'Idempotency-Key' => 'customer-return-split-disposition-001',
        ])->assertCreated();

        $this->assertSame('0.400', $batch->fresh()->remaining_qty);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $batch->getKey(),
            'movement_type' => StockMovement::TYPE_CUSTOMER_RETURN_IN,
            'direction' => 'in',
            'quantity' => '1.000',
            'source_type' => 'customer_return',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $batch->getKey(),
            'movement_type' => StockMovement::TYPE_DAMAGE_OUT,
            'direction' => 'out',
            'quantity' => '0.600',
            'source_type' => 'customer_return',
        ]);
    }

    public function test_customer_return_detail_is_not_accessible_from_another_shop(): void
    {
        [$shop, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $posted = $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-tenant-owner-001',
        ])->assertCreated();

        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $otherOwner = User::factory()->create([
            'shop_id' => $otherShop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($otherShop);
        Sanctum::actingAs($otherOwner, ['app']);

        $this->getJson('/api/v1/customer-returns/'.$posted->json('data.id'))->assertNotFound();
        $this->getJson('/api/v1/sales/'.$sale->getKey().'/return-eligibility')->assertNotFound();
    }

    public function test_reusing_idempotency_key_with_changed_payload_is_rejected_without_mutation(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $headers = ['Idempotency-Key' => 'customer-return-idempotency-conflict-001'];
        $payload = $this->returnPayload($saleItem, $batch);

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, $headers)
            ->assertCreated();
        $payload['reason'] = 'अलग कारण';

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, $headers)
            ->assertConflict();

        $this->assertSame(1, DB::table('customer_returns')->where('sale_id', $sale->getKey())->count());
        $this->assertSame('1.000', $batch->fresh()->remaining_qty);
    }

    public function test_expired_disposition_posts_expiry_out_and_does_not_increase_available_stock(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);
        $batch->forceFill(['expiry_date' => CarbonImmutable::now()->subDay()->toDateString()])->save();

        $payload = $this->returnPayload($saleItem, $batch);
        $payload['return_amount'] = '0.00';
        $payload['credit_adjustment_amount'] = '0.00';
        $payload['items'][0]['dispositions'][0]['disposition'] = 'EXPIRED';

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $payload, [
            'Idempotency-Key' => 'customer-return-expired-001',
        ])->assertCreated()
            ->assertJsonPath('data.return_amount', '0.00');

        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $sale->shop_id,
            'batch_id' => $batch->getKey(),
            'movement_type' => StockMovement::TYPE_EXPIRY_OUT,
            'direction' => 'out',
            'quantity' => '1.000',
            'source_type' => 'customer_return',
        ]);
        $this->assertDatabaseMissing('ledger_entries', [
            'shop_id' => $sale->shop_id,
            'sale_id' => $sale->getKey(),
            'entry_kind' => 'CUSTOMER_RETURN',
        ]);
    }

    public function test_return_posting_from_another_shop_is_rejected_without_mutation(): void
    {
        [$shop, , , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $otherOwner = User::factory()->create([
            'shop_id' => $otherShop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($otherShop);
        Sanctum::actingAs($otherOwner, ['app']);

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-cross-shop-001',
        ])->assertNotFound();

        $this->assertDatabaseCount('customer_returns', 0);
        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
    }

    public function test_return_date_before_sale_date_or_after_today_is_rejected(): void
    {
        [$shop, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);

        $beforeSale = $this->returnPayload($saleItem, $batch);
        $beforeSale['return_date'] = CarbonImmutable::parse($sale->getRawOriginal('sale_date'))->subDay()->toDateString();
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $beforeSale, [
            'Idempotency-Key' => 'customer-return-date-before-sale-001',
        ])->assertUnprocessable();

        $future = $this->returnPayload($saleItem, $batch);
        $future['return_date'] = CarbonImmutable::now($shop->timezone)->addDay()->toDateString();
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $future, [
            'Idempotency-Key' => 'customer-return-date-future-001',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('customer_returns', 0);
        $this->assertSame('0.000', $batch->fresh()->remaining_qty);
    }

    /**
     * @return array{Shop, User, Customer, Product, ProductBatch, Sale, SaleItem}
     */
    private function makeSaleContext(string $paymentChoice = Sale::PAYMENT_CHOICE_UNPAID): array
    {
        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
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
            'selling_price' => '200.00',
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
        $batch = ProductBatch::query()->create([
            'product_id' => $product->getKey(),
            'batch_code' => 'RETURN-LOT-01',
            'identity_key' => 'RETURN-LOT-01',
            'received_at' => now(),
            'expiry_date' => now()->addYear()->toDateString(),
            'unit_cost' => '10.0000',
            'created_from_type' => 'purchase',
            'created_from_id' => 9001,
            'created_from_line_id' => 9001,
            'created_by' => $owner->getKey(),
        ]);
        app(StockMovementPostingService::class)->post(
            (int) $product->getKey(),
            (int) $batch->getKey(),
            StockMovement::TYPE_PURCHASE_IN,
            '5.000',
            now(),
            'purchase',
            9001,
            9001,
            (int) $owner->getKey(),
        );
        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            $paymentChoice,
            CarbonImmutable::now()->subDay(),
            '1000.00',
            'Customer Return API test sale',
            'customer-return-sale-'.uniqid(),
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );
        $saleItem = $sale->items()->firstOrFail();

        return [$shop, $owner, $customer, $product, $batch->fresh(), $sale, $saleItem];
    }

    public function test_posted_customer_return_blocks_later_sale_revision(): void
    {
        [, $owner, , , $batch, $sale, $saleItem] = $this->makeSaleContext();
        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', $this->returnPayload($saleItem, $batch), [
            'Idempotency-Key' => 'customer-return-blocks-sale-revision-001',
        ])->assertCreated();

        app(CurrentShop::class)->set($sale->shop);

        $this->expectException(ConflictHttpException::class);

        app(SaleRevisionService::class)->reviseDescription(
            $owner,
            $sale,
            'बदला हुआ विवरण',
            'वापसी पोस्ट होने के बाद संशोधन रोकना',
            'sale-revision-after-return-001',
        );
    }

    private function returnPayload(SaleItem $saleItem, ProductBatch $batch): array
    {
        return [
            'return_date' => CarbonImmutable::now()->toDateString(),
            'return_amount' => '200.00',
            'cash_refund_amount' => '0.00',
            'credit_adjustment_amount' => '200.00',
            'reason' => 'ग्राहक ने माल वापस किया',
            'items' => [[
                'sale_item_id' => $saleItem->getKey(),
                'quantity' => '1.000',
                'dispositions' => [[
                    'batch_id' => $batch->getKey(),
                    'disposition' => 'SALEABLE',
                    'quantity' => '1.000',
                ]],
            ]],
        ];
    }
}
