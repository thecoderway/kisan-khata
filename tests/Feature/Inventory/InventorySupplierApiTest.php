<?php

namespace Tests\Feature\Inventory;

use App\Models\Shop;
use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Supplier;
use App\Tenancy\CurrentShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventorySupplierApiTest extends TestCase
{
    use RefreshDatabase;

    private function userFor(Shop $shop, string $role = User::ROLE_OWNER): User
    {
        return User::factory()->create([
            'shop_id' => $shop->id,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function productFor(Shop $shop): Product
    {
        app(CurrentShop::class)->set($shop);

        $unitId = (int) DB::table('units')
            ->where('shop_id', $shop->id)
            ->where('unit_code', 'kg')
            ->value('id');

        return Product::query()->create([
            'name' => 'यूरिया',
            'unit_id' => $unitId,
            'selling_price' => '275.50',
            'expiry_applicable' => false,
        ]);
    }

    private function purchaseItem(Product $product): array
    {
        return [
            'product_id' => $product->id,
            'batch_code' => 'SUPPLIER-LOT-01',
            'quantity' => '12.500',
            'unit_cost' => '20.0000',
            'manufacturing_date' => null,
            'expiry_date' => null,
        ];
    }

    public function test_owner_can_create_update_deactivate_and_reactivate_supplier_with_audit_history(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $created = $this->postJson('/api/v1/inventory/suppliers', ['name' => '  किसान सेवा केंद्र  '])
            ->assertCreated()
            ->assertJsonPath('data.name', 'किसान सेवा केंद्र')
            ->assertJsonPath('data.is_active', true);

        $supplierId = (int) $created->json('data.id');

        $this->patchJson("/api/v1/inventory/suppliers/{$supplierId}", ['name' => 'किसान सेवा भंडार'])
            ->assertOk()
            ->assertJsonPath('data.name', 'किसान सेवा भंडार');

        $this->postJson("/api/v1/inventory/suppliers/{$supplierId}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/inventory/suppliers')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/inventory/suppliers?status=all')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/inventory/suppliers/{$supplierId}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'action' => 'inventory.supplier.created',
            'entity_type' => 'inventory.Supplier',
            'entity_id' => $supplierId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'action' => 'inventory.supplier.updated',
            'entity_type' => 'inventory.Supplier',
            'entity_id' => $supplierId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'action' => 'inventory.supplier.deactivated',
            'entity_type' => 'inventory.Supplier',
            'entity_id' => $supplierId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $owner->id,
            'action' => 'inventory.supplier.activated',
            'entity_type' => 'inventory.Supplier',
            'entity_id' => $supplierId,
        ]);
    }

    public function test_staff_can_only_view_active_suppliers_and_cannot_manage_them(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        Sanctum::actingAs($owner, ['app']);

        $active = $this->postJson('/api/v1/inventory/suppliers', ['name' => 'सक्रिय सप्लायर'])
            ->assertCreated()
            ->json('data.id');
        $inactive = $this->postJson('/api/v1/inventory/suppliers', ['name' => 'निष्क्रिय सप्लायर'])
            ->assertCreated()
            ->json('data.id');
        $this->postJson("/api/v1/inventory/suppliers/{$inactive}/deactivate")->assertOk();

        $staff = $this->userFor($shop, User::ROLE_STAFF);
        Sanctum::actingAs($staff, ['app']);

        $this->getJson('/api/v1/inventory/suppliers?status=all')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active);

        $this->postJson('/api/v1/inventory/suppliers', ['name' => 'स्टाफ सप्लायर'])
            ->assertForbidden();
        $this->patchJson("/api/v1/inventory/suppliers/{$active}", ['name' => 'बदला हुआ नाम'])
            ->assertForbidden();
        $this->postJson("/api/v1/inventory/suppliers/{$active}/deactivate")
            ->assertForbidden();
    }

    public function test_supplier_references_are_tenant_scoped_and_posted_purchase_history_survives_deactivation(): void
    {
        $shop = Shop::factory()->create();
        $otherShop = Shop::factory()->create();
        $owner = $this->userFor($shop);
        $product = $this->productFor($shop);
        Sanctum::actingAs($owner, ['app']);

        app(CurrentShop::class)->set($otherShop);
        $foreignSupplier = Supplier::query()->create([
            'name' => 'दूसरे दुकान का सप्लायर',
            'is_active' => true,
        ]);
        app(CurrentShop::class)->set($shop);

        $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-08',
            'supplier_id' => $foreignSupplier->id,
            'items' => [$this->purchaseItem($product)],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id']);

        $this->patchJson("/api/v1/inventory/suppliers/{$foreignSupplier->id}", ['name' => 'अनधिकृत बदलाव'])
            ->assertNotFound();

        $supplierResponse = $this->postJson('/api/v1/inventory/suppliers', ['name' => 'पुराना सप्लायर'])
            ->assertCreated();
        $supplierId = (int) $supplierResponse->json('data.id');

        $purchase = $this->postJson('/api/v1/inventory/purchases', [
            'purchase_date' => '2026-12-08',
            'supplier_id' => $supplierId,
            'items' => [$this->purchaseItem($product)],
        ])->assertCreated();
        $purchaseId = (int) $purchase->json('data.id');

        $this->postJson("/api/v1/inventory/purchases/{$purchaseId}/post")->assertOk();
        $this->postJson("/api/v1/inventory/suppliers/{$supplierId}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->getJson("/api/v1/inventory/purchases/{$purchaseId}")
            ->assertOk()
            ->assertJsonPath('data.supplier.id', $supplierId)
            ->assertJsonPath('data.supplier.name', 'पुराना सप्लायर');
    }
}
