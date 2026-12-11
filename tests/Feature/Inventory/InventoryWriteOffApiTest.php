<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryWriteOffApiTest extends TestCase
{
    use RefreshDatabase;

    private function setupShop(bool $expiryApplicable = false): array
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
            'expiry_applicable' => $expiryApplicable,
        ]);

        return [$shop, $owner, $product];
    }

    private function createBatch(Product $product, User $owner, string $expiryDate = '2027-01-01'): int
    {
        Sanctum::actingAs($owner, ['app']);
        $response = $this->postJson('/api/v1/inventory/opening-stocks', [
            'stock_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id,
                'batch_code' => 'WRITE-OFF-LOT',
                'quantity' => '20.000',
                'unit_cost' => '100.0000',
                'expiry_date' => $expiryDate,
            ]],
        ])->assertCreated();
        $id = (int) $response->json('data.id');
        $this->postJson("/api/v1/inventory/opening-stocks/{$id}/post")->assertOk();

        return (int) DB::table('product_batches')->where('shop_id', $owner->shop_id)->where('identity_key', 'WRITE-OFF-LOT')->value('id');
    }

    public function test_damage_write_off_posts_damage_movement_and_is_idempotent_without_financial_effects(): void
    {
        [, $owner, $product] = $this->setupShop();
        $batchId = $this->createBatch($product, $owner);
        $response = $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id,
                'batch_id' => $batchId,
                'write_off_type' => 'damage',
                'quantity' => '2.500',
                'reason' => 'पैक फट गया',
            ]],
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = (int) $response->json('data.id');

        $this->postJson("/api/v1/inventory/write-offs/{$id}/post")->assertOk()->assertJsonPath('data.status', 'posted');
        $this->assertSame('17.500', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));
        $this->postJson("/api/v1/inventory/write-offs/{$id}/post")->assertOk();
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'inventory_write_off')->where('movement_type', 'damage_out')->count());
        $this->assertSame(0, DB::table('sales')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('payments')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('financial_transactions')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('ledger_entries')->where('shop_id', $owner->shop_id)->count());
        $this->assertSame(0, DB::table('customer_accounts')->where('shop_id', $owner->shop_id)->count());
    }

    public function test_expiry_write_off_requires_expired_batch_and_posts_expiry_movement(): void
    {
        [, $owner, $product] = $this->setupShop(true);
        $batchId = $this->createBatch($product, $owner, '2026-12-09');
        $response = $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id,
                'batch_id' => $batchId,
                'write_off_type' => 'expiry',
                'quantity' => '3.000',
                'reason' => 'समाप्ति तारीख निकल गई',
            ]],
        ])->assertCreated();
        $this->postJson('/api/v1/inventory/write-offs/'.$response->json('data.id').'/post')
            ->assertOk()
            ->assertJsonPath('data.items.0.write_off_type', 'expiry');
        $this->assertSame('expiry_out', DB::table('stock_movements')->where('source_type', 'inventory_write_off')->value('movement_type'));
        $this->assertSame('17.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));
    }

    public function test_expiry_write_off_rejects_unexpired_batch_and_insufficient_stock_is_atomic(): void
    {
        [, $owner, $product] = $this->setupShop();
        $batchId = $this->createBatch($product, $owner, '2027-01-01');
        $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id, 'batch_id' => $batchId, 'write_off_type' => 'expiry',
                'quantity' => '1.000', 'reason' => 'समाप्ति जांच',
            ]],
        ])->assertUnprocessable();

        $short = $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id, 'batch_id' => $batchId, 'write_off_type' => 'damage',
                'quantity' => '25.000', 'reason' => 'अधिक मात्रा',
            ]],
        ])->assertCreated();
        $this->postJson('/api/v1/inventory/write-offs/'.$short->json('data.id').'/post')->assertUnprocessable();
        $this->assertSame('20.000', DB::table('product_batches')->where('id', $batchId)->value('remaining_qty'));
    }

    public function test_staff_can_read_but_cannot_create_or_post_write_offs(): void
    {
        [, $owner, $product] = $this->setupShop();
        $batchId = $this->createBatch($product, $owner);
        $staff = User::factory()->create(['shop_id' => $owner->shop_id, 'role' => User::ROLE_STAFF, 'is_active' => true]);
        Sanctum::actingAs($staff, ['app']);
        $this->getJson('/api/v1/inventory/write-offs')->assertOk();
        $draft = $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id, 'batch_id' => $batchId, 'write_off_type' => 'damage',
                'quantity' => '1.000', 'reason' => 'स्टाफ अनुमति',
            ]],
        ])->assertForbidden();

        Sanctum::actingAs($owner, ['app']);
        $document = $this->postJson('/api/v1/inventory/write-offs', [
            'write_off_date' => '2026-12-10',
            'items' => [[
                'product_id' => $product->id, 'batch_id' => $batchId, 'write_off_type' => 'damage',
                'quantity' => '1.000', 'reason' => 'पोस्ट अनुमति जांच',
            ]],
        ])->assertCreated();
        Sanctum::actingAs($staff, ['app']);
        $this->postJson('/api/v1/inventory/write-offs/'.$document->json('data.id').'/post')->assertForbidden();
    }
}
