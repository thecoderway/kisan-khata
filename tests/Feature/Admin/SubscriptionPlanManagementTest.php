<?php

namespace Tests\Feature\Admin;

use App\Models\Shop;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubscriptionPlanManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsPlatformAdmin(): static
    {
        $admin = User::factory()->create([
            'shop_id' => null,
            'role' => User::ROLE_PLATFORM_OWNER,
            'email_verified_at' => now(),
            'is_active' => true,
        ]);

        return $this->actingAs($admin, 'admin')->withSession([
            'platform_admin_authenticated_at' => now()->timestamp,
            'platform_admin_last_activity_at' => now()->timestamp,
        ]);
    }

    public function test_platform_admin_can_list_and_create_a_subscription_plan(): void
    {
        $this->actingAsPlatformAdmin()
            ->get(route('admin.subscription-plans.index'))
            ->assertOk()
            ->assertSee('Free Trial')
            ->assertSee('सब्सक्रिप्शन प्लान');

        $this->post(route('admin.subscription-plans.store'), [
            'name' => 'Basic',
            'slug' => 'basic',
            'description' => 'Basic plan',
            'monthly_price' => null,
            'annual_price' => null,
            'trial_duration_months' => null,
            'limits_json' => '',
            'features_json' => '',
            'is_active' => '1',
            'sort_order' => 10,
        ])->assertRedirect(route('admin.subscription-plans.index'));

        $this->assertDatabaseHas('subscription_plans', [
            'slug' => 'basic',
            'name' => 'Basic',
            'monthly_price' => null,
            'annual_price' => null,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('platform_admin_audit_events', [
            'event' => 'subscription_plan.created',
        ]);
    }

    public function test_platform_admin_can_update_plan_and_audit_changed_fields(): void
    {
        $plan = SubscriptionPlan::query()->create([
            'slug' => 'basic',
            'name' => 'Basic',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAsPlatformAdmin()
            ->put(route('admin.subscription-plans.update', $plan), [
                'name' => 'Basic Plus',
                'slug' => 'basic',
                'description' => 'Updated',
                'monthly_price' => '199.00',
                'annual_price' => null,
                'trial_duration_months' => null,
                'limits_json' => '{"users":5,"enabled":true}',
                'features_json' => '{"reports":true}',
                'is_active' => '1',
                'sort_order' => 2,
            ])->assertRedirect(route('admin.subscription-plans.index'));

        $plan->refresh();
        $this->assertSame('Basic Plus', $plan->name);
        $this->assertSame('199.00', $plan->monthly_price);
        $this->assertSame(['users' => 5, 'enabled' => true], $plan->limits_json);
        $this->assertDatabaseHas('platform_admin_audit_events', [
            'event' => 'subscription_plan.updated',
        ]);
    }

    public function test_invalid_prices_and_non_object_or_nested_json_are_rejected(): void
    {
        $this->actingAsPlatformAdmin()
            ->from(route('admin.subscription-plans.create'))
            ->post(route('admin.subscription-plans.store'), [
                'name' => 'Invalid',
                'slug' => 'invalid',
                'monthly_price' => '-1',
                'annual_price' => null,
                'trial_duration_months' => null,
                'limits_json' => '',
                'features_json' => '',
                'is_active' => '1',
                'sort_order' => 0,
            ])
            ->assertRedirect(route('admin.subscription-plans.create'))
            ->assertSessionHasErrors('monthly_price');

        $this->from(route('admin.subscription-plans.create'))
            ->post(route('admin.subscription-plans.store'), [
                'name' => 'Invalid',
                'slug' => 'invalid',
                'monthly_price' => '0',
                'annual_price' => null,
                'trial_duration_months' => null,
                'limits_json' => '[1,2]',
                'features_json' => '',
                'is_active' => '1',
                'sort_order' => 0,
            ])
            ->assertRedirect(route('admin.subscription-plans.create'))
            ->assertSessionHasErrors('limits_json');

        $this->from(route('admin.subscription-plans.create'))
            ->post(route('admin.subscription-plans.store'), [
                'name' => 'Invalid',
                'slug' => 'invalid',
                'monthly_price' => '0',
                'annual_price' => null,
                'trial_duration_months' => null,
                'limits_json' => '',
                'features_json' => '{"nested":{"value":1}}',
                'is_active' => '1',
                'sort_order' => 0,
            ])
            ->assertRedirect(route('admin.subscription-plans.create'))
            ->assertSessionHasErrors('features_json');

        $this->assertDatabaseMissing('subscription_plans', ['slug' => 'invalid']);
    }

    public function test_free_trial_slug_cannot_be_changed_or_plan_deactivated(): void
    {
        $plan = SubscriptionPlan::query()->where('slug', 'free-trial')->firstOrFail();

        $this->actingAsPlatformAdmin()
            ->from(route('admin.subscription-plans.edit', $plan))
            ->put(route('admin.subscription-plans.update', $plan), [
                'name' => 'Free Trial',
                'slug' => 'trial-renamed',
                'is_active' => '1',
                'sort_order' => 0,
            ])
            ->assertSessionHasErrors('slug');

        $this->patch(route('admin.subscription-plans.toggle-active', $plan))
            ->assertSessionHasErrors('plan');

        $this->assertTrue($plan->fresh()->is_active);
        $this->assertSame('free-trial', $plan->fresh()->slug);
    }

    public function test_referenced_plans_can_be_deactivated_without_deleting_subscription_history(): void
    {
        $plan = SubscriptionPlan::query()->create([
            'slug' => 'standard',
            'name' => 'Standard',
            'is_active' => true,
            'sort_order' => 2,
        ]);
        $shop = Shop::factory()->create();
        $subscriptionId = DB::table('subscriptions')->insertGetId([
            'shop_id' => $shop->id,
            'subscription_plan_id' => $plan->id,
            'billing_interval' => 'monthly',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsPlatformAdmin()
            ->patch(route('admin.subscription-plans.toggle-active', $plan))
            ->assertRedirect();

        $this->assertFalse($plan->fresh()->is_active);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscriptionId, 'subscription_plan_id' => $plan->id]);
        $this->assertDatabaseHas('platform_admin_audit_events', ['event' => 'subscription_plan.deactivated']);
    }

    public function test_guests_and_shop_users_cannot_access_plan_management(): void
    {
        $this->get(route('admin.subscription-plans.index'))->assertRedirect(route('admin.login'));

        $shop = Shop::factory()->create();
        $shopUser = User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);

        $this->actingAs($shopUser, 'admin')
            ->get(route('admin.subscription-plans.index'))
            ->assertForbidden();
    }
}
