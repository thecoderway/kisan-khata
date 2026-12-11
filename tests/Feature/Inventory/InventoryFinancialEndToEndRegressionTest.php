<?php

namespace Tests\Feature\Inventory;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\ReconciliationService;
use App\Modules\Financial\Application\SalePostingService;
use App\Modules\Financial\Application\SaleRevisionService;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Services\StockLedgerReconciliationService;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryFinancialEndToEndRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_sale_revision_customer_and_supplier_returns_adjustment_and_write_off_reconcile_together(): void
    {
        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($shop);
        Sanctum::actingAs($owner, ['app']);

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

        $supplier = $this->postJson('/api/v1/inventory/suppliers', [
            'name' => 'किसान सेवा केंद्र',
        ])->assertCreated()->json('data');

        $purchaseResponse = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => CarbonImmutable::now()->toDateString(),
            'supplier_id' => $supplier['id'],
            'items' => [[
                'product_id' => $product->getKey(),
                'batch_code' => 'E2E-REGRESSION-LOT',
                'quantity' => '20.000',
                'unit_cost' => '20.0000',
                'manufacturing_date' => null,
                'expiry_date' => null,
            ]],
        ])->assertCreated();
        $purchaseId = (int) $purchaseResponse->json('data.id');
        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")
            ->assertOk()->assertJsonPath('data.status', 'posted');

        // HTTP middleware resolves and clears tenant context per request. Re-establish it
        // before invoking application services directly in this integration test.
        app(CurrentShop::class)->set($shop);

        $purchaseItem = DB::table('purchase_items')
            ->where('shop_id', $shop->getKey())
            ->where('purchase_id', $purchaseId)
            ->first();
        $this->assertNotNull($purchaseItem);
        $batchId = (int) $purchaseItem->batch_id;
        $this->assertSame('20.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::now()->subDay(),
            '1000.00',
            'Combined inventory and financial regression',
            'inventory-financial-e2e-sale-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );
        $originalItem = $sale->items()->firstOrFail();
        $this->assertSame('15.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $revision = app(SaleRevisionService::class)->reviseDescription(
            $owner,
            $sale,
            $sale->description,
            'मात्रा 5 से 4 KG सही की',
            'inventory-financial-e2e-revision-001',
            [[
                'product_id' => $product->getKey(),
                'quantity' => '4.000',
                'lineage_key' => $originalItem->lineage_key,
            ]],
        );
        $this->assertSame(1, (int) $revision->revision_number);
        $this->assertSame('16.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));
        $this->assertSame('1000.00', $sale->fresh()->amount);

        // Customer Return references the immutable lineage anchor (revision 0),
        // while eligibility resolves its latest snapshot and remaining batch allocations.
        $this->postJson('/api/v1/sales/'.$sale->getKey().'/returns', [
            'return_date' => CarbonImmutable::now()->toDateString(),
            'return_amount' => '200.00',
            'cash_refund_amount' => '0.00',
            'credit_adjustment_amount' => '200.00',
            'reason' => 'ग्राहक ने एक KG माल वापस किया',
            'items' => [[
                'sale_item_id' => $originalItem->getKey(),
                'quantity' => '1.000',
                'dispositions' => [[
                    'batch_id' => $batchId,
                    'disposition' => 'SALEABLE',
                    'quantity' => '1.000',
                ]],
            ]],
        ], ['Idempotency-Key' => 'inventory-financial-e2e-customer-return-001'])
            ->assertCreated()->assertJsonPath('data.status', 'POSTED');
        $this->assertSame('17.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $financialBeforeStockOnlyOperations = [
            'payments' => DB::table('payments')->where('shop_id', $shop->getKey())->count(),
            'financial_transactions' => DB::table('financial_transactions')->where('shop_id', $shop->getKey())->count(),
            'ledger_entries' => DB::table('ledger_entries')->where('shop_id', $shop->getKey())->count(),
        ];

        $supplierReturn = $this->postJson('/api/v1/inventory/supplier-returns', [
            'supplier_id' => $supplier['id'],
            'return_date' => CarbonImmutable::now()->toDateString(),
            'notes' => 'संयुक्त regression परीक्षण',
            'items' => [[
                'purchase_id' => $purchaseId,
                'purchase_item_id' => (int) $purchaseItem->id,
                'product_id' => $product->getKey(),
                'batch_id' => $batchId,
                'quantity' => '2.000',
                'reason' => 'पैक क्षतिग्रस्त था',
            ]],
        ])->assertCreated();
        $supplierReturnId = (int) $supplierReturn->json('data.id');
        $this->postJson("/api/v1/inventory/supplier-returns/{$supplierReturnId}/post")
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame('15.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $adjustment = $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => CarbonImmutable::now()->toDateString(),
            'reason' => 'भौतिक स्टॉक मिलान',
            'items' => [[
                'product_id' => $product->getKey(),
                'adjustment_type' => 'adjustment_in',
                'batch_mode' => 'existing_batch',
                'batch_id' => $batchId,
                'quantity' => '1.000',
            ]],
        ])->assertCreated();
        $adjustmentId = (int) $adjustment->json('data.id');
        $this->postJson("/api/v1/inventory/adjustments/{$adjustmentId}/post")
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame('16.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $writeOff = $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => CarbonImmutable::now()->toDateString(),
            'items' => [[
                'product_id' => $product->getKey(),
                'batch_id' => $batchId,
                'write_off_type' => 'damage',
                'quantity' => '1.000',
                'reason' => 'क्षतिग्रस्त पैक',
            ]],
        ])->assertCreated();
        $writeOffId = (int) $writeOff->json('data.id');
        $this->postJson("/api/v1/inventory/write-offs/{$writeOffId}/post")
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame('15.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $this->assertSame(
            $financialBeforeStockOnlyOperations,
            [
                'payments' => DB::table('payments')->where('shop_id', $shop->getKey())->count(),
                'financial_transactions' => DB::table('financial_transactions')->where('shop_id', $shop->getKey())->count(),
                'ledger_entries' => DB::table('ledger_entries')->where('shop_id', $shop->getKey())->count(),
            ],
            'Supplier Return, Adjustment and Write-off must not create financial postings.',
        );

        app(CurrentShop::class)->set($shop);
        $financialReconciliation = app(ReconciliationService::class)->reconcileCustomer($customer);
        $this->assertTrue(
            $financialReconciliation['consistent'],
            json_encode($financialReconciliation['discrepancies']),
        );

        $stockDiscrepancies = app(StockLedgerReconciliationService::class)->inspect(true);
        $this->assertCount(0, $stockDiscrepancies, json_encode($stockDiscrepancies->all()));

        $this->assertSame(1, DB::table('sale_revisions')->where('sale_id', $sale->getKey())->count());
        $this->assertSame(1, DB::table('customer_returns')->where('sale_id', $sale->getKey())->count());
        $this->assertSame(1, DB::table('inventory_supplier_return_documents')->where('id', $supplierReturnId)->where('status', 'posted')->count());
        $this->assertSame(1, DB::table('inventory_adjustment_documents')->where('id', $adjustmentId)->where('status', 'posted')->count());
        $this->assertSame(1, DB::table('inventory_write_off_documents')->where('id', $writeOffId)->where('status', 'posted')->count());
    }
}
