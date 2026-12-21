<?php

namespace Tests\Feature\Auth;

use App\Models\Shop;
use App\Models\User;
use App\Notifications\Auth\BrandedVerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_registration_creates_shop_and_user_atomically_and_logs_in(): void
    {
        Notification::fake();

        $response = $this->post(route('register'), [
            'shop_name' => 'Shree Kisan Seva',
            'owner_name' => 'Ramesh Gurjar',
            'mobile' => '9876543210',
            'email' => 'owner@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'shop_id' => 999,
            'role' => User::ROLE_PLATFORM_OWNER,
        ]);

        $shop = Shop::query()->where('name', 'Shree Kisan Seva')->firstOrFail();
        $user = User::query()->where('email', 'owner@example.com')->firstOrFail();

        $response->assertRedirect(route('verification.notice'));
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, BrandedVerifyEmailNotification::class);
        $this->assertSame($shop->id, $user->shop_id);
        $this->assertSame(User::ROLE_OWNER, $user->role);
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
        $this->assertDatabaseCount('shops', 1);
        $this->assertDatabaseCount('users', 1);
        $policy = DB::table('interest_policies')
            ->where('shop_id', $shop->id)
            ->where('policy_code', 'DEFAULT')
            ->first();
        $this->assertNotNull($policy);
        $this->assertDatabaseHas('interest_policy_versions', [
            'shop_id' => $shop->id,
            'interest_policy_id' => $policy->id,
            'version_number' => 1,
            'effective_from' => now('Asia/Kolkata')->toDateString(),
            'monthly_rate_percent' => '0.00000000',
            'grace_days' => 30,
            'capitalization_enabled' => false,
            'payment_waterfall' => 'PRINCIPAL_FIRST',
            'annual_settlement_month_1' => 3,
            'annual_settlement_day_1' => 30,
            'annual_settlement_month_2' => 10,
            'annual_settlement_day_2' => 30,
            'created_by' => $user->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'shop_id' => $shop->id,
            'user_id' => $user->id,
            'action' => 'financial.shop_interest_policy_initialized',
            'entity_type' => 'interest_policy_version',
        ]);
        $this->assertDatabaseHas('user_audit_logs', [
            'shop_id' => $shop->id,
            'actor_user_id' => $user->id,
            'target_user_id' => $user->id,
            'action' => 'user.created',
            'reason' => 'Initial shop registration',
        ]);

        $audit = DB::table('user_audit_logs')
            ->where('target_user_id', $user->id)
            ->where('action', 'user.created')
            ->first();

        $this->assertSame([
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ], json_decode($audit->new_values, true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_registration_rejects_duplicate_owner_mobile(): void
    {
        $shop = Shop::factory()->create();
        User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'mobile' => '9876543210',
        ]);

        $response = $this->from(route('register'))->post(route('register'), [
            'shop_name' => 'Another Shop',
            'owner_name' => 'Another Owner',
            'mobile' => '9876543210',
            'email' => 'another@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertRedirect(route('register'));
        $response->assertSessionHasErrors('mobile');
        $this->assertDatabaseCount('shops', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_user_can_login_and_logout_with_session_authentication(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email' => 'login@example.com',
            'password' => Hash::make('StrongPass123'),
            'is_active' => true,
        ]);

        $this->post(route('login'), [
            'email' => 'login@example.com',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertOk();

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inactive_shop_users_cannot_login(): void
    {
        $shop = Shop::factory()->create(['status' => Shop::STATUS_SUSPENDED]);
        User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email' => 'suspended@example.com',
            'password' => Hash::make('StrongPass123'),
            'is_active' => true,
        ]);

        $this->from(route('login'))->post(route('login'), [
            'email' => 'suspended@example.com',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_tenant_login_rejects_users_without_a_shop(): void
    {
        User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email' => 'platform@example.com',
            'password' => Hash::make('StrongPass123'),
            'is_active' => true,
        ]);

        $this->from(route('login'))->post(route('login'), [
            'email' => 'platform@example.com',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_web_first_login_forces_password_change_before_dashboard_access(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_STAFF,
            'email' => 'first-login@example.com',
            'password' => 'Temporary123',
            'must_change_password' => true,
            'is_active' => true,
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'Temporary123',
        ])->assertRedirect(route('password.first-login.edit'));

        $this->assertAuthenticatedAs($user);

        $this->get(route('dashboard'))
            ->assertRedirect(route('password.first-login.edit'));

        $this->get(route('password.first-login.edit'))->assertOk();

        $this->post(route('password.first-login.update'), [
            'current_password' => 'Temporary123',
            'password' => 'NewSecure123',
            'password_confirmation' => 'NewSecure123',
        ])->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->must_change_password);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_login_failures_are_limited_per_account_across_different_ips(): void
    {
        $shop = Shop::factory()->create();
        User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email' => 'protected@example.com',
            'password' => Hash::make('CorrectPass123'),
            'is_active' => true,
        ]);

        foreach (range(1, 5) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->from(route('login'))
                ->post(route('login'), [
                    'email' => 'PROTECTED@example.com',
                    'password' => 'WrongPass123',
                ])->assertRedirect(route('login'))
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.25'])
            ->from(route('login'))
            ->post(route('login'), [
                'email' => 'protected@example.com',
                'password' => 'WrongPass123',
            ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_password_reset_revokes_all_api_tokens_and_database_sessions(): void
    {
        $shop = Shop::factory()->create();
        $user = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'email' => 'reset-security@example.com',
            'password' => Hash::make('OldPass123'),
            'is_active' => true,
        ]);

        $token = $user->createToken('old-device');
        $sessionId = 'old-browser-session';
        DB::table(config('session.table', 'sessions'))->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Security test',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $resetToken = app('auth.password.broker')->createToken($user);

        $this->post(route('password.store'), [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'NewSecure123',
            'password_confirmation' => 'NewSecure123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewSecure123', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing(config('session.table', 'sessions'), ['id' => $sessionId]);
        $this->withToken($token->plainTextToken)->getJson('/api/user')->assertUnauthorized();
    }
}
