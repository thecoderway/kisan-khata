<?php

namespace Tests\Feature\Financial;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconciliationWorkspaceViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_reconciliation_without_manual_refresh_and_with_guarded_repair_form(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('financial.workspace', ['section' => 'reconciliation']))
            ->assertOk()
            ->assertSee('लेखा मिलान')
            ->assertSee('financial-customer-search')
            ->assertDontSee('financial-refresh')
            ->assertSee('projection-repair-card')
            ->assertSee('projection-repair-reason')
            ->assertSee('सुधार का कारण (अनिवार्य)');
    }

    public function test_staff_cannot_open_reconciliation_workspace_or_projection_repair_form(): void
    {
        $shop = Shop::factory()->create();
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('financial.workspace', ['section' => 'reconciliation']))
            ->assertForbidden();
    }
}
