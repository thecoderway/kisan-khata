<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionOwnerPlansTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = User::ROLE_OWNER, ?Shop $shop = null): User
    {
        $shop ??= Shop::factory()->create();

        return User::factory()->create([
            'shop_id' => $shop->id,
            'role' => $role,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_owner_can_view_active_plans_and_current_shop_subscription(): void
    {
        $shop = Shop::factory()->create();
        $owner = $this->makeUser(User::ROLE_OWNER, $shop);
        $plan = SubscriptionPlan::query()->create([
            'slug' => 'standard', 'name' => 'Standard',
            'description' => 'दुकान के लिए Standard प्लान',
            'monthly_price' => '199.00', 'annual_price' => '1999.00',
            'limits_json' => ['users' => 5], 'features_json' => ['reports' => true],
            'is_active' => true, 'sort_order' => 10,
        ]);
        $otherPlan = SubscriptionPlan::query()->create([
            'slug' => 'basic', 'name' => 'Basic',
            'monthly_price' => '99.00', 'annual_price' => '999.00',
            'limits_json' => [], 'features_json' => [],
            'is_active' => true, 'sort_order' => 20,
        ]);
        Subscription::query()->create([
            'shop_id' => $shop->id, 'subscription_plan_id' => $plan->id,
            'billing_interval' => Subscription::BILLING_INTERVAL_MONTHLY,
            'status' => Subscription::STATUS_ACTIVE,
            'starts_at' => now()->subDays(5), 'ends_at' => now()->addDays(25),
        ]);

        $this->actingAs($owner)->get(route('subscription.index'))
            ->assertOk()->assertSee('आपका मौजूदा प्लान')->assertSee('Standard')
            ->assertSee('₹199.00')->assertSee('सक्रिय')->assertSee('यह आपका सक्रिय प्लान है')
            ->assertSee(route('subscription.index', ['billing' => 'monthly', 'plan' => $otherPlan->slug]))
            ->assertDontSee(route('subscription.index', ['billing' => 'monthly', 'plan' => $plan->slug]));

        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_owner_can_select_plan_and_billing_interval_without_changing_subscription(): void
    {
        $owner = $this->makeUser();
        SubscriptionPlan::query()->create([
            'slug' => 'basic', 'name' => 'Basic',
            'monthly_price' => '99.00', 'annual_price' => '999.00',
            'is_active' => true, 'sort_order' => 1,
        ]);

        $this->actingAs($owner)
            ->get(route('subscription.index', ['billing' => 'annual', 'plan' => 'basic']))
            ->assertOk()->assertSee('वार्षिक')->assertSee('₹999.00')->assertSee('यह प्लान चुना गया है');

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_inactive_plans_are_not_visible_or_selectable(): void
    {
        $owner = $this->makeUser();
        SubscriptionPlan::query()->create([
            'slug' => 'hidden', 'name' => 'Hidden Plan',
            'is_active' => false, 'sort_order' => 1,
        ]);

        $this->actingAs($owner)->get(route('subscription.index', ['plan' => 'hidden']))
            ->assertOk()->assertDontSee('Hidden Plan');
    }

    public function test_staff_and_manager_cannot_access_owner_subscription_page(): void
    {
        foreach ([User::ROLE_MANAGER, User::ROLE_STAFF] as $role) {
            $this->actingAs($this->makeUser($role))
                ->get(route('subscription.index'))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('subscription.index'))->assertRedirect(route('login'));
    }

    public function test_owner_sees_only_their_own_shop_subscription(): void
    {
        $shopA = Shop::factory()->create();
        $shopB = Shop::factory()->create();
        $ownerA = $this->makeUser(User::ROLE_OWNER, $shopA);
        $plan = SubscriptionPlan::query()->create([
            'slug' => 'basic', 'name' => 'Basic', 'is_active' => true, 'sort_order' => 1,
        ]);
        Subscription::query()->create([
            'shop_id' => $shopB->id, 'subscription_plan_id' => $plan->id,
            'billing_interval' => Subscription::BILLING_INTERVAL_MONTHLY,
            'status' => Subscription::STATUS_ACTIVE, 'starts_at' => now(),
        ]);

        $this->actingAs($ownerA)->get(route('subscription.index'))
            ->assertOk()->assertSee('अभी कोई सब्सक्रिप्शन जानकारी उपलब्ध नहीं है');

        $this->assertDatabaseCount('subscriptions', 1);
    }
}
