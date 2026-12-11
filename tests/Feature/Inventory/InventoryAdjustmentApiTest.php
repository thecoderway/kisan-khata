<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\InventoryAdjustmentDocument;
use App\Modules\Inventory\Domain\Models\Product;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryAdjustmentApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupShop(): array
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($shop);
        $unitId = (int) DB::table('units')->where('shop_id', $shop->id)->where('unit_code', 'kg')->value('id');
        $product = Product::query()->create([
            'name' => 'यूरिया',
            'unit_id' => $unitId,
            'selling_price' => '275.50',
            'expiry_applicable' => false,
        ]);

        return [$shop, $owner, $product];
    }

    private function createExistingBatch(Product $product, User $owner): int
    {
        Sanctum::actingAs($owner, ['app']);
        $response = $this->postJson('/api/v1/inventory/opening-stocks', [
            'stock_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id,
                'batch_code' => 'ORIGINAL-LOT',
                'quantity' => '20.000',
                'unit_cost' => '100.0000',
            ]],
        ])->assertCreated();

        $documentId = (int) $response->json('data.id');
        $this->postJson("/api/v1/inventory/opening-stocks/{$documentId}/post")->assertOk();

        return (int) DB::table('product_batches')
            ->where('shop_id', $owner->shop_id)
            ->where('identity_key', 'ORIGINAL-LOT')
            ->value('id');
    }

    public function test_adjustment_in_existing_batch_and_out_post_through_immutable_ledger(): void
    {
        [, $owner, $product] = $this->setupShop();
        $batchId = $this->createExistingBatch($product, $owner);

        $created = $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => '2026-12-10',
            'reason' => 'भौतिक स्टॉक मिलान',
            'items' => [[
                'product_id' => $product->id,
                'adjustment_type' => 'adjustment_in',
                'batch_mode' => 'existing_batch',
                'batch_id' => $batchId,
                'quantity' => '2.500',
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.document_number', 'ADJ-2026-000001')
            ->assertJsonPath('data.status', 'draft');

        $adjustmentId = (int) $created->json('data.id');
        $this->postJson("/api/v1/inventory/adjustments/{$adjustmentId}/post")
            ->assertOk()
            ->assertJsonPath('data.status', InventoryAdjustmentDocument::STATUS_POSTED);
        $this->assertSame('22.500', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));

        $this->postJson("/api/v1/inventory/adjustments/{$adjustmentId}/post")->assertOk();
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'adjustment')->count());

        $decrease = $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => '2026-12-10',
            'reason' => 'टूटा हुआ पैक अलग किया',
            'items' => [[
                'product_id' => $product->id,
                'adjustment_type' => 'adjustment_out',
                'batch_mode' => 'existing_batch',
                'batch_id' => $batchId,
                'quantity' => '1.250',
            ]],
        ])->assertCreated();
        $decreaseId = (int) $decrease->json('data.id');
        $this->postJson("/api/v1/inventory/adjustments/{$decreaseId}/post")->assertOk();
        $this->assertSame('21.250', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));
        $this->assertSame(0, DB::table('sales')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('payments')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('financial_transactions')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('ledger_entries')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('customer_accounts')->where('shop_id', $owner->shop_id)->count());
    }

    public function test_adjustment_can_create_new_batch_and_stock_only_enters_via_adjustment_movement(): void
    {
        [, $owner, $product] = $this->setupShop();
        Sanctum::actingAs($owner, ['app']);

        $response = $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => '2026-12-10',
            'reason' => 'पुराने रिकॉर्ड में छूटा स्टॉक',
            'items' => [[
                'product_id' => $product->id,
                'adjustment_type' => 'adjustment_in',
                'batch_mode' => 'new_batch',
                'batch_code' => 'FOUND-LOT',
                'quantity' => '7.125',
                'unit_cost' => '123.4500',
                'manufacturing_date' => null,
                'expiry_date' => null,
            ]],
        ])->assertCreated();

        $documentId = (int) $response->json('data.id');
        $this->assertDatabaseMissing('product_batches', [
            'shop_id' => $owner->shop_id,
            'identity_key' => 'FOUND-LOT',
        ]);

        $this->postJson("/api/v1/inventory/adjustments/{$documentId}/post")->assertOk();
        $batch = DB::table('product_batches')
            ->where('shop_id', $owner->shop_id)
            ->where('identity_key', 'FOUND-LOT')
            ->first();

        $this->assertNotNull($batch);
        $this->assertSame('7.125', $batch->remaining_qty);
        $this->assertSame('adjustment', $batch->created_from_type);
        $this->assertSame('adjustment_in', DB::table('stock_movements')->where('source_type', 'adjustment')->value('movement_type'));
    }

    public function test_insufficient_stock_rolls_back_entire_adjustment_and_staff_is_read_only(): void
    {
        [, $owner, $product] = $this->setupShop();
        $batchId = $this->createExistingBatch($product, $owner);

        $response = $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => '2026-12-10',
            'reason' => 'गलत मात्रा जांच',
            'items' => [[
                'product_id' => $product->id,
                'adjustment_type' => 'adjustment_out',
                'batch_mode' => 'existing_batch',
                'batch_id' => $batchId,
                'quantity' => '25.000',
            ]],
        ])->assertCreated();
        $documentId = (int) $response->json('data.id');

        $this->postJson("/api/v1/inventory/adjustments/{$documentId}/post")->assertServerError();
        $this->assertSame('20.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));
        $this->assertSame(0, DB::table('stock_movements')->where('source_type', 'adjustment')->count());
        $this->assertSame('draft', DB::table('inventory_adjustment_documents')->where('id', $documentId)->value('status'));

        $staff = User::factory()->create([
            'shop_id' => $owner->shop_id,
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);
        Sanctum::actingAs($staff, ['app']);
        $this->getJson('/api/v1/inventory/adjustments')->assertOk();
        $this->postJson('/api/v1/inventory/adjustments', [
            'adjustment_date' => '2026-12-10',
            'reason' => 'स्टाफ अनुमति जांच',
            'items' => [[
                'product_id' => $product->id,
                'adjustment_type' => 'adjustment_in',
                'batch_mode' => 'existing_batch',
                'batch_id' => $batchId,
                'quantity' => '1.000',
            ]],
        ])->assertForbidden();
    }
}
