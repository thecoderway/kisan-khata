<?php

namespace Tests\Feature\Admin;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_uses_separate_guard_and_opens_shops_list(): void
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email' => 'platform@example.com',
            'password' => Hash::make('VeryStrongAdmin123'),
            'email_verified_at' => now(),
            'is_active' => true,
        ]);
        Shop::factory()->create(['name' => 'Shree Kisan Store']);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'VeryStrongAdmin123',
        ])->assertRedirect(route('admin.shops.index'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('web');
        $this->get(route('admin.shops.index'))
            ->assertOk()
            ->assertSee('Shree Kisan Store');
    }

    public function test_shop_owner_cannot_access_platform_admin_routes(): void
    {
        $shop = Shop::factory()->create();
        $owner = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'admin')
            ->get(route('admin.shops.index'))
            ->assertForbidden();
    }

    public function test_admin_routes_redirect_guests_to_admin_login(): void
    {
        $this->get(route('admin.shops.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_shop_list_supports_search_status_and_detail_page(): void
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
        ]);
        Shop::factory()->create([
            'name' => 'Shree Kisan Store',
            'owner_name' => 'Ramesh',
            'status' => Shop::STATUS_ACTIVE,
        ]);
        Shop::factory()->create([
            'name' => 'Other Store',
            'owner_name' => 'Suresh',
            'status' => Shop::STATUS_SUSPENDED,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.shops.index', ['search' => 'Ramesh', 'status' => 'active']))
            ->assertOk()
            ->assertSee('Shree Kisan Store')
            ->assertDontSee('Other Store');

        $shop = Shop::query()->where('name', 'Shree Kisan Store')->firstOrFail();

        $this->get(route('admin.shops.show', $shop))
            ->assertOk()
            ->assertSee('Ramesh')
            ->assertSee('दुकान के यूज़र');
    }
}
