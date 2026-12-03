<?php

namespace Tests\Feature\Auth;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardFinancialSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_current_shop_financial_balances_without_leaking_other_shops(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $customerId = DB::table('customers')->insertGetId([
            'shop_id' => $shop->getKey(),
            'name_original' => 'Dashboard Customer',
            'name_original_language' => 'en',
            'name_en' => 'Dashboard Customer',
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('customer_accounts')->insert([
            'shop_id' => $shop->getKey(),
            'customer_id' => $customerId,
            'principal_balance' => '1250.00',
            'interest_balance' => '175.50',
            'total_payable' => '1425.50',
            'projection_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherShop = Shop::factory()->create();
        $otherOwner = User::factory()->create([
            'shop_id' => $otherShop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
        $otherCustomerId = DB::table('customers')->insertGetId([
            'shop_id' => $otherShop->getKey(),
            'name_original' => 'Other Shop Customer',
            'name_original_language' => 'en',
            'name_en' => 'Other Shop Customer',
            'status' => 'active',
            'created_by' => $otherOwner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('customer_accounts')->insert([
            'shop_id' => $otherShop->getKey(),
            'customer_id' => $otherCustomerId,
            'principal_balance' => '99000.00',
            'interest_balance' => '8800.00',
            'total_payable' => '107800.00',
            'projection_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('इस महीने की बिक्री')
            ->assertSee('इस महीने कुल जमा')
            ->assertSee('मूलधन में कुल बाकी')
            ->assertSee('बिक्री की बाकी उधारी + मूलधन में समायोजित बाकी लेट फीस')
            ->assertSee('लेट फीस बाकी')
            ->assertSee('₹1,250.00')
            ->assertSee('₹175.50')
            ->assertDontSee('₹99,000.00')
            ->assertDontSee('₹8,800.00');
    }
}
