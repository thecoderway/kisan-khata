<?php

namespace App\Modules\Subscriptions\Application;

use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StartShopTrial
{
    public function for(Shop $shop): Subscription
    {
        $gracePeriodDays = (int) config('subscriptions.grace_period_days', 3);

        if ($gracePeriodDays < 0) {
            throw new InvalidArgumentException('Subscription grace period configuration is invalid.');
        }

        return DB::transaction(function () use ($shop, $gracePeriodDays): Subscription {
            $lockedShop = Shop::query()->whereKey($shop->getKey())->lockForUpdate()->firstOrFail();

            $existingSubscription = Subscription::query()
                ->where('shop_id', $lockedShop->getKey())
                ->latest('id')
                ->first();

            if ($existingSubscription) {
                return $existingSubscription;
            }

            $plan = SubscriptionPlan::query()
                ->where('slug', 'free-trial')
                ->where('is_active', true)
                ->firstOrFail();

            $durationMonths = (int) ($plan->trial_duration_months ?? config('subscriptions.trial_duration_months', 3));

            if ($durationMonths < 1) {
                throw new InvalidArgumentException('Subscription trial duration must be at least one month.');
            }

            $startsAt = Carbon::now($lockedShop->timezone ?: config('app.timezone'));
            $trialEndsAt = $startsAt->copy()->addMonthsNoOverflow($durationMonths);

            return Subscription::query()->create([
                'shop_id' => $lockedShop->getKey(),
                'subscription_plan_id' => $plan->getKey(),
                'billing_interval' => Subscription::BILLING_INTERVAL_TRIAL,
                'status' => Subscription::STATUS_TRIAL,
                'starts_at' => $startsAt->copy()->utc(),
                'ends_at' => $trialEndsAt->copy()->utc(),
                'trial_ends_at' => $trialEndsAt->copy()->utc(),
                'grace_ends_at' => $trialEndsAt->copy()->addDays($gracePeriodDays)->utc(),
            ]);
        });
    }
}
