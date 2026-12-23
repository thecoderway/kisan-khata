<?php

namespace Tests\Feature\Subscriptions;

use App\Models\PlatformPaymentSetting;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SubscriptionExpiryEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function owner(Shop $shop): User
    {
        return User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function paidPlan(): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create([
            'slug' => 'expiry-test-plan',
            'name' => 'Expiry Test',
            'monthly_price' => '199.00',
            'annual_price' => '1999.00',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function createSubscription(
        Shop $shop,
        SubscriptionPlan $plan,
        string $status,
        Carbon $endsAt,
        Carbon $graceEndsAt,
    ): Subscription {
        return Subscription::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => $status === Subscription::STATUS_TRIAL
                ? Subscription::BILLING_INTERVAL_TRIAL
                : Subscription::BILLING_INTERVAL_MONTHLY,
            'status' => $status,
            'starts_at' => $endsAt->copy()->subMonth(),
            'ends_at' => $endsAt,
            'trial_ends_at' => $status === Subscription::STATUS_TRIAL ? $endsAt : null,
            'grace_ends_at' => $graceEndsAt,
        ]);
    }

    public function test_expired_subscription_is_read_only_at_the_exact_grace_boundary_but_data_remains_readable(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 12:00:00', 'UTC'));

        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $owner = $this->owner($shop);
        $plan = $this->paidPlan();

        $this->createSubscription(
            $shop,
            $plan,
            Subscription::STATUS_ACTIVE,
            now()->subDays(3),
            now(),
        );

        $this->actingAs($owner)
            ->get(route('customers.index'))
            ->assertOk();

        // Read-only reporting workspaces remain available after expiry.
        $this->actingAs($owner)
            ->get(route('financial.workspace', ['section' => 'sales']))
            ->assertOk();

        $this->actingAs($owner)
            ->get(route('inventory.reports'))
            ->assertOk();

        // Middleware must reject writes before controller validation or mutation.
        $this->actingAs($owner)
            ->post(route('customers.store'), [])
            ->assertForbidden();

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_subscription_expiry_command_is_idempotent_and_preserves_subscription_history(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 12:00:00', 'UTC'));

        $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
        $plan = $this->paidPlan();
        $subscription = $this->createSubscription(
            $shop,
            $plan,
            Subscription::STATUS_TRIAL,
            now()->subDays(3),
            now(),
        );

        $this->artisan('subscriptions:expire')
            ->expectsOutput('Expired 1 subscription(s).')
            ->assertExitCode(0);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->getKey(),
            'status' => Subscription::STATUS_EXPIRED,
        ]);

        $this->artisan('subscriptions:expire')
            ->expectsOutput('Expired 0 subscription(s).')
            ->assertExitCode(0);

        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_legacy_shop_without_subscription_is_not_locked_and_expired_owner_can_submit_renewal(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->owner($shop);

        // No subscription row: retain the documented legacy compatibility policy.
        $this->actingAs($owner)
            ->post(route('customers.store'), [])
            ->assertSessionHasErrors();

        $plan = $this->paidPlan();
        $this->createSubscription(
            $shop,
            $plan,
            Subscription::STATUS_ACTIVE,
            now()->subDays(3),
            now()->subDay(),
        );

        // The payment endpoint is available only when platform UPI is enabled.
        // Configure it so this request reaches validation instead of the controller's 403 guard.
        PlatformPaymentSetting::query()->create([
            'upi_id' => 'kisan@examplebank',
            'payee_name' => 'Kisan Khata Services',
            'is_enabled' => true,
        ]);

        // Payment submission is deliberately exempt so an expired shop can renew.
        $this->from(route('subscription.index'))
            ->post(route('subscription.payments.store'), [])
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_approved_renewal_restores_write_access_after_grace_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 12:00:00', 'UTC'));

        $shop = Shop::factory()->create(['timezone' => 'UTC']);
        $owner = $this->owner($shop);
        $plan = $this->paidPlan();

        $this->createSubscription(
            $shop,
            $plan,
            Subscription::STATUS_ACTIVE,
            now()->subDays(3),
            now()->subDay(),
        );

        $payment = SubscriptionPayment::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => Subscription::BILLING_INTERVAL_MONTHLY,
            'amount' => '199.00',
            'currency' => 'INR',
            'utr' => 'EXPIRYRENEW123',
            'screenshot_path' => 'subscription-payments/'.$shop->id.'/proof.png',
            'status' => SubscriptionPayment::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')->withSession([
            'platform_admin_authenticated_at' => now()->timestamp,
            'platform_admin_last_activity_at' => now()->timestamp,
        ])->post(route('admin.subscription-payments.approve', $payment))
            ->assertRedirect();

        $this->assertDatabaseHas('subscriptions', [
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'status' => Subscription::STATUS_ACTIVE,
        ]);

        $this->actingAs($owner)
            ->post(route('customers.store'), [])
            ->assertSessionHasErrors();

        $this->assertDatabaseCount('subscriptions', 2);
    }
}
