<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubscriptionExpiryEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(Shop $shop, string $status, mixed $graceEndsAt): Subscription
    {
        $plan = SubscriptionPlan::query()->where('slug', 'free-trial')->firstOrFail();

        return Subscription::query()->create([
            'shop_id' => $shop->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'billing_interval' => $status === Subscription::STATUS_TRIAL ? 'trial' : 'monthly',
            'status' => $status,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
            'trial_ends_at' => $status === Subscription::STATUS_TRIAL ? now()->subDay() : null,
            'grace_ends_at' => $graceEndsAt,
        ]);
    }

    private function owner(Shop $shop): User
    {
        return User::factory()->create([
            'shop_id' => $shop->getKey(),
            'role' => User::ROLE_OWNER,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_expired_shop_can_read_subscription_page_but_cannot_create_customers(): void
    {
        $shop = Shop::factory()->create(['timezone' => 'UTC']);
        $owner = $this->owner($shop);
        $this->subscription($shop, Subscription::STATUS_TRIAL, now()->subSecond());

        $this->actingAs($owner)
            ->get(route('subscription.index'))
            ->assertOk();

        $this->post(route('customers.store'), [])
            ->assertForbidden();
    }

    public function test_expiry_command_marks_grace_expired_subscriptions_without_deleting_them_and_is_idempotent(): void
    {
        $shop = Shop::factory()->create(['timezone' => 'UTC']);
        $subscription = $this->subscription($shop, Subscription::STATUS_TRIAL, now()->subSecond());

        Artisan::call('subscriptions:expire');

        $this->assertSame(Subscription::STATUS_EXPIRED, $subscription->fresh()->status);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription->getKey()]);

        Artisan::call('subscriptions:expire');

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertSame(Subscription::STATUS_EXPIRED, $subscription->fresh()->status);
    }

    public function test_api_writes_are_blocked_after_grace_period(): void
    {
        $shop = Shop::factory()->create(['timezone' => 'UTC']);
        $owner = $this->owner($shop);
        $this->subscription($shop, Subscription::STATUS_ACTIVE, now()->subSecond());

        Sanctum::actingAs($owner, ['app']);

        $this->postJson('/api/v1/products', [])
            ->assertForbidden();
    }
}
