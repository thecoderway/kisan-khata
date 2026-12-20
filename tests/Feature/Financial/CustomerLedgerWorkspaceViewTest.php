<?php

namespace Tests\Feature\Financial;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerLedgerWorkspaceViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_customer_ledger_with_compact_filter_disclosure(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get(route('financial.workspace', ['section' => 'ledger']))
            ->assertOk()
            ->assertSee('ग्राहक खाता-बही')
            ->assertSee('financial-ledger-filter-details')
            ->assertSee('financial-ledger-filter-summary')
            ->assertSee('financial-customer-search')
            ->assertSee('financial-period')
            ->assertDontSee('financial-refresh');
    }

    public function test_staff_can_open_customer_ledger_with_the_same_read_only_filters(): void
    {
        $shop = Shop::factory()->create();
        $staff = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->get(route('financial.workspace', ['section' => 'ledger']))
            ->assertOk()
            ->assertSee('financial-ledger-filter-details')
            ->assertSee('financial-ledger-filter-summary')
            ->assertDontSee('financial-refresh');
    }
}
