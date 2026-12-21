<?php

namespace Tests\Feature\Admin;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\Admin\PlatformAdminLoginOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_requires_email_otp_before_authenticated_session_is_created(): void
    {
        Notification::fake();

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
        ])->assertRedirect(route('admin.otp.create'));

        $this->assertGuest('admin');
        $this->assertGuest('web');
        Notification::assertSentTo($admin, PlatformAdminLoginOtpNotification::class);

        $notification = Notification::sent($admin, PlatformAdminLoginOtpNotification::class)->first();
        $code = $notification->code();

        $this->get(route('admin.otp.create'))->assertOk();
        $this->post(route('admin.otp.verify'), ['code' => $code])
            ->assertRedirect(route('admin.shops.index'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('web');
        $this->get(route('admin.shops.index'))
            ->assertOk()
            ->assertSee('Shree Kisan Store');
    }

    public function test_invalid_otp_does_not_authenticate_platform_admin(): void
    {
        Notification::fake();

        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.otp.create'));

        $this->post(route('admin.otp.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest('admin');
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
            ->withSession([
                'platform_admin_authenticated_at' => now()->timestamp,
                'platform_admin_last_activity_at' => now()->timestamp,
            ])
            ->get(route('admin.shops.index', ['search' => 'Ramesh', 'status' => 'active']))
            ->assertOk()
            ->assertSee('Shree Kisan Store')
            ->assertDontSee('Other Store');

        $shop = Shop::query()->where('name', 'Shree Kisan Store')->firstOrFail();

        $this->withSession([
            'platform_admin_authenticated_at' => now()->timestamp,
            'platform_admin_last_activity_at' => now()->timestamp,
        ])->get(route('admin.shops.show', $shop))
            ->assertOk()
            ->assertSee('Ramesh')
            ->assertSee('दुकान के यूज़र');
    }

    public function test_expired_otp_cannot_be_used(): void
    {
        Notification::fake();

        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.otp.create'));

        $notification = Notification::sent($admin, PlatformAdminLoginOtpNotification::class)->first();
        $challengeId = session('platform_admin_otp_challenge');
        $this->travel(6)->minutes();

        $this->post(route('admin.otp.verify'), ['code' => $notification->code()])
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
        $this->assertDatabaseHas('platform_admin_login_challenges', [
            'id' => $challengeId,
        ]);
    }

    public function test_successfully_used_otp_cannot_be_replayed(): void
    {
        Notification::fake();

        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.otp.create'));

        $notification = Notification::sent($admin, PlatformAdminLoginOtpNotification::class)->first();
        $code = $notification->code();

        $this->post(route('admin.otp.verify'), ['code' => $code])
            ->assertRedirect(route('admin.shops.index'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->post(route('admin.otp.verify'), ['code' => $code])
            ->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_otp_is_hashed_and_five_failed_attempts_invalidate_challenge(): void
    {
        Notification::fake();

        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.otp.create'));

        $notification = Notification::sent($admin, PlatformAdminLoginOtpNotification::class)->first();
        $challengeId = session('platform_admin_otp_challenge');

        $challenge = (array) DB::table('platform_admin_login_challenges')
            ->where('id', $challengeId)
            ->first();

        $this->assertNotSame($notification->code(), $challenge['code_hash']);
        $this->assertSame(64, strlen($challenge['code_hash']));

        foreach (range(1, 5) as $attempt) {
            $this->post(route('admin.otp.verify'), ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        $this->get(route('admin.otp.create'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_platform_admin_idle_session_expires_after_fifteen_minutes(): void
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $authenticatedAt = now()->subMinutes(16)->timestamp;

        $this->actingAs($admin, 'admin')
            ->withSession([
                'platform_admin_authenticated_at' => $authenticatedAt,
                'platform_admin_last_activity_at' => $authenticatedAt,
            ])
            ->get(route('admin.shops.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_platform_admin_absolute_session_expires_after_eight_hours(): void
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        $authenticatedAt = now()->subHours(9)->timestamp;

        $this->actingAs($admin, 'admin')
            ->withSession([
                'platform_admin_authenticated_at' => $authenticatedAt,
                'platform_admin_last_activity_at' => now()->timestamp,
            ])
            ->get(route('admin.shops.index'))
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_admin_responses_include_security_and_no_store_headers(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private, max-age=0')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_inactive_platform_admin_cannot_start_otp_login(): void
    {
        Notification::fake();

        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => false,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
        $this->assertGuest('admin');
    }
}
