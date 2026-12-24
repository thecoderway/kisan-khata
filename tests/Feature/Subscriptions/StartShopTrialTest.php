<?php

namespace Tests\Feature\Subscriptions;

use App\Models\PlatformSubscriptionSetting;
use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Modules\Subscriptions\Application\StartShopTrial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StartShopTrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_starts_a_three_calendar_month_trial_for_a_shop_without_grace_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'Asia/Kolkata'));

        try {
            $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);

            $subscription = app(StartShopTrial::class)->for($shop);

            $this->assertSame(Subscription::STATUS_TRIAL, $subscription->status);
            $this->assertSame('trial', $subscription->billing_interval);
            $this->assertSame('2027-03-22 10:00:00', $subscription->trial_ends_at->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'));
            $this->assertNull($subscription->grace_ends_at);
            $this->assertNotNull($shop->fresh()->free_trial_started_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_global_day_trial_uses_exact_configured_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'Asia/Kolkata'));

        try {
            PlatformSubscriptionSetting::query()->firstOrFail()->update([
                'trial_duration_unit' => 'days',
                'trial_duration_value' => 7,
            ]);

            $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
            $subscription = app(StartShopTrial::class)->for($shop);

            $this->assertSame('2026-12-29 10:00:00', $subscription->ends_at->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'));
            $this->assertNull($subscription->grace_ends_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_zero_day_trial_creates_an_expired_subscription_without_trial_access(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'Asia/Kolkata'));

        try {
            PlatformSubscriptionSetting::query()->firstOrFail()->update([
                'trial_duration_unit' => 'days',
                'trial_duration_value' => 0,
            ]);

            $shop = Shop::factory()->create(['timezone' => 'Asia/Kolkata']);
            $subscription = app(StartShopTrial::class)->for($shop);

            $this->assertSame(Subscription::STATUS_EXPIRED, $subscription->status);
            $this->assertSame($subscription->starts_at->toDateTimeString(), $subscription->ends_at->toDateTimeString());
            $this->assertNotNull($shop->fresh()->free_trial_started_at);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_starting_a_trial_again_does_not_create_a_duplicate_trial(): void
    {
        $shop = Shop::factory()->create();

        $first = app(StartShopTrial::class)->for($shop);
        $second = app(StartShopTrial::class)->for($shop);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, Subscription::query()->where('shop_id', $shop->getKey())->count());
    }
}
