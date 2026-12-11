<?php

namespace Tests\Feature\Financial;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Financial\Application\SalePostingService;
use App\Modules\Financial\Application\SaleRevisionService;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBatch;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Services\StockMovementPostingService;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SaleInventoryRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_reducing_then_increasing_sale_quantity_posts_compensating_movements_and_immutable_snapshots(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'REVISION-BATCH', '8.000', '2027-01-01', 7001);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '800.00',
            'Inventory revision sale',
            'sale-inventory-revision-post-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );
        $originalItem = $sale->items()->firstOrFail();
        $originalOut = StockMovement::query()
            ->where('source_type', 'sale_item')
            ->where('source_id', $sale->getKey())
            ->where('source_line_id', $originalItem->getKey())
            ->firstOrFail();

        $revisions = app(SaleRevisionService::class);
        $firstRevision = $revisions->reviseDescription(
            $owner,
            $sale,
            $sale->description,
            'मात्रा 5 से 3 KG सही की',
            'sale-inventory-revision-reduce-001',
            [[
                'product_id' => $product->getKey(),
                'quantity' => '3.000',
                'lineage_key' => $originalItem->lineage_key,
            ]],
        );

        $this->assertSame(1, (int) $firstRevision->revision_number);
        $this->assertSame('5.000', $batch->fresh()->remaining_qty);
        $this->assertSame('5.000', $originalOut->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $batch->getKey(),
            'movement_type' => StockMovement::TYPE_CUSTOMER_RETURN_IN,
            'quantity' => '2.000',
            'source_type' => 'sale_revision',
            'source_id' => $firstRevision->getKey(),
            'source_line_id' => $originalItem->getKey(),
        ]);

        $secondRevision = $revisions->reviseDescription(
            $owner,
            $sale,
            $sale->description,
            'मात्रा 3 से 4 KG की',
            'sale-inventory-revision-increase-001',
            [[
                'product_id' => $product->getKey(),
                'quantity' => '4.000',
                'lineage_key' => $originalItem->lineage_key,
            ]],
        );

        $this->assertSame(2, (int) $secondRevision->revision_number);
        $this->assertSame('4.000', $batch->fresh()->remaining_qty);
        $this->assertSame('3.000', $sale->items()->where('revision_number', 1)->firstOrFail()->quantity);
        $this->assertSame('4.000', $sale->items()->where('revision_number', 2)->firstOrFail()->quantity);
        $this->assertSame(3, $sale->items()->count());
        $this->assertDatabaseHas('stock_movements', [
            'shop_id' => $shop->getKey(),
            'batch_id' => $batch->getKey(),
            'movement_type' => StockMovement::TYPE_SALE_OUT,
            'quantity' => '1.000',
            'source_type' => 'sale_revision_item',
            'source_id' => $secondRevision->getKey(),
            'source_line_id' => $originalItem->getKey(),
        ]);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->getKey(),
            'amount' => '800.00',
            'product_total' => '1102.00',
        ]);
        $this->assertSame(2, DB::table('sale_revisions')->where('sale_id', $sale->getKey())->count());
    }

    public function test_api_revision_applies_product_quantity_when_presence_marker_is_submitted(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'API-REVISION-BATCH', '8.000', '2027-01-01', 7002);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '800.00',
            'API inventory revision sale',
            'sale-inventory-revision-api-post-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );
        $originalItem = $sale->items()->firstOrFail();

        Sanctum::actingAs($owner, ['app']);

        $revisionResponse = $this->postJson('/api/v1/sales/'.$sale->getKey().'/revision', [
            'description' => $sale->description,
            'reason' => 'मात्रा 5 से 3 KG सही की',
            'items_present' => '1',
            'items' => [[
                'product_id' => $product->getKey(),
                'quantity' => '3.000',
                'lineage_key' => $originalItem->lineage_key,
            ]],
        ], ['Idempotency-Key' => 'sale-inventory-revision-api-001'])
            ->assertCreated()
            ->assertJsonPath('data.new_values.items.0.quantity', '3.000');

        $revisionNumber = (int) $revisionResponse->json('data.revision_number');

        $this->getJson('/api/v1/sales/'.$sale->getKey())
            ->assertOk()
            ->assertJsonFragment([
                'product_name' => 'यूरिया',
                'quantity' => '3.000',
                'revision_number' => $revisionNumber,
            ]);

        $this->assertSame('5.000', $batch->fresh()->remaining_qty);
        $this->assertSame('5.000', $originalItem->fresh()->quantity);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->getKey(),
            'revision_number' => $revisionNumber,
            'quantity' => '3.000',
            'lineage_key' => $originalItem->lineage_key,
        ]);
    }

    public function test_revision_cannot_remove_every_product_or_change_financial_sale_amount(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'REVISION-EMPTY-BATCH', '8.000', '2027-01-01', 7003);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '800.00',
            'Sale must retain a product value at least equal to its financial amount',
            'sale-inventory-revision-empty-post-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );

        $movementCount = StockMovement::query()->where('shop_id', $shop->getKey())->count();

        try {
            app(SaleRevisionService::class)->reviseDescription(
                $owner,
                $sale,
                $sale->description,
                'गलती से सभी उत्पाद हटाने का प्रयास',
                'sale-inventory-revision-empty-001',
                [],
            );
            $this->fail('A revision that removes every item must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertSame(1, $sale->items()->where('revision_number', 0)->count());
        $this->assertSame(0, DB::table('sale_revisions')->where('sale_id', $sale->getKey())->count());
        $this->assertSame($movementCount, StockMovement::query()->where('shop_id', $shop->getKey())->count());
        $this->assertSame('3.000', $batch->fresh()->remaining_qty);
        $this->assertDatabaseHas('sales', [
            'id' => $sale->getKey(),
            'amount' => '800.00',
            'product_total' => '1377.50',
        ]);
    }

    public function test_manager_and_staff_cannot_initiate_sale_revisions(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'REVISION-AUTH-BATCH', '8.000', '2027-01-01', 7004);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '800.00',
            'Authorization revision sale',
            'sale-inventory-revision-auth-post-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );

        foreach ([User::ROLE_MANAGER, User::ROLE_STAFF] as $index => $role) {
            $actor = User::factory()->create([
                'shop_id' => $shop->getKey(),
                'role' => $role,
                'is_active' => true,
            ]);

            try {
                app(SaleRevisionService::class)->reviseDescription(
                    $actor,
                    $sale,
                    $sale->description,
                    'अनधिकृत बिक्री संशोधन प्रयास',
                    'sale-inventory-revision-auth-'.$index,
                    [[
                        'product_id' => $product->getKey(),
                        'quantity' => '4.000',
                        'lineage_key' => $sale->items()->firstOrFail()->lineage_key,
                    ]],
                );
                $this->fail('Only an active Owner may revise a Sale.');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(0, DB::table('sale_revisions')->where('sale_id', $sale->getKey())->count());
        $this->assertSame('3.000', $batch->fresh()->remaining_qty);
        $this->assertSame(1, $sale->items()->count());
    }

    public function test_replaying_same_sale_revision_idempotency_key_does_not_duplicate_stock_movements(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'REVISION-IDEMPOTENCY-BATCH', '8.000', '2027-01-01', 7005);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '800.00',
            'Idempotent inventory revision',
            'sale-inventory-revision-idempotency-post-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );
        $lineageKey = $sale->items()->firstOrFail()->lineage_key;
        $service = app(SaleRevisionService::class);
        $items = [[
            'product_id' => $product->getKey(),
            'quantity' => '3.000',
            'lineage_key' => $lineageKey,
        ]];

        $first = $service->reviseDescription(
            $owner,
            $sale,
            $sale->description,
            'एक ही अनुरोध दोबारा भेजने की जाँच',
            'sale-inventory-revision-idempotency-001',
            $items,
        );
        $movementCount = StockMovement::query()->where('shop_id', $shop->getKey())->count();

        $replayed = $service->reviseDescription(
            $owner,
            $sale,
            $sale->description,
            'एक ही अनुरोध दोबारा भेजने की जाँच',
            'sale-inventory-revision-idempotency-001',
            $items,
        );

        $this->assertSame($first->getKey(), $replayed->getKey());
        $this->assertSame(1, DB::table('sale_revisions')->where('sale_id', $sale->getKey())->count());
        $this->assertSame($movementCount, StockMovement::query()->where('shop_id', $shop->getKey())->count());
        $this->assertSame('5.000', $batch->fresh()->remaining_qty);
    }

    public function test_sale_revision_rejects_a_product_from_another_shop_without_stock_changes(): void
    {
        [$shop, $owner, $customer, $product] = $this->makeProductSaleContext();
        $batch = $this->receiveBatch($product, $owner, 'REVISION-CROSS-SHOP-BATCH', '8.000', '2027-01-01', 7006);

        $sale = app(SalePostingService::class)->post(
            $owner,
            $customer,
            Sale::PAYMENT_CHOICE_UNPAID,
            CarbonImmutable::parse('2026-11-01'),
            '800.00',
            'Cross-shop inventory revision',
            'sale-inventory-revision-cross-shop-post-001',
            [['product_id' => $product->getKey(), 'quantity' => '5.000']],
        );

        $otherShop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        app(CurrentShop::class)->set($otherShop);
        $otherUnitId = (int) DB::table('units')
            ->where('shop_id', $otherShop->getKey())
            ->where('unit_code', 'kg')
            ->value('id');
        $foreignProduct = Product::query()->create([
            'name' => 'दूसरी दुकान का उत्पाद',
            'unit_id' => $otherUnitId,
            'selling_price' => '275.50',
            'expiry_applicable' => false,
        ]);
        app(CurrentShop::class)->set($shop);

        $movementCount = StockMovement::query()->where('shop_id', $shop->getKey())->count();

        try {
            app(SaleRevisionService::class)->reviseDescription(
                $owner,
                $sale,
                $sale->description,
                'दूसरी दुकान का उत्पाद जोड़ने का प्रयास',
                'sale-inventory-revision-cross-shop-001',
                [[
                    'product_id' => $foreignProduct->getKey(),
                    'quantity' => '3.000',
                ]],
            );
            $this->fail('A Sale revision must reject products owned by another Shop.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertSame(0, DB::table('sale_revisions')->where('sale_id', $sale->getKey())->count());
        $this->assertSame($movementCount, StockMovement::query()->where('shop_id', $shop->getKey())->count());
        $this->assertSame('3.000', $batch->fresh()->remaining_qty);
        $this->assertSame(1, $sale->items()->where('revision_number', 0)->count());
    }

    /**
     * @return array{Shop, User, Customer, Product}
     */
    private function makeProductSaleContext(): array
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

        return [$shop, $owner, Customer::query()->findOrFail($customerId), $product];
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
