<?php

namespace Tests\Feature\Financial;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LateFeeHistoryWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_late_fee_history_as_a_separate_read_only_workspace(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('financial.workspace', ['section' => 'interest-history']))
            ->assertOk()
            ->assertSee('लेट फीस इतिहास')
            ->assertSee('interest-history-customer-search')
            ->assertDontSee('interest-history-refresh')
            ->assertDontSee('financial-refresh')
            ->assertSee('financial-history-filters')
            ->assertSee('interest-history-detail-drawer')
            ->assertSee('interest-run-detail')
            ->assertDontSee('open-shop-policy-drawer')
            ->assertDontSee('shop-policy-form');
    }

    public function test_late_fee_settings_page_no_longer_contains_calculation_history_controls(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('financial.workspace', ['section' => 'interest']))
            ->assertOk()
            ->assertSee('लेट फीस की सेटिंग')
            ->assertSee('open-shop-policy-drawer')
            ->assertSee('shop-policy-form')
            ->assertDontSee('interest-history-customer-search')
            ->assertDontSee('interest-history-refresh');
    }

    public function test_staff_cannot_open_owner_only_late_fee_history_workspace(): void
    {
        $shop = Shop::factory()->create();
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('financial.workspace', ['section' => 'interest-history']))
            ->assertForbidden();
    }
}
