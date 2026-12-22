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
        $durationMonths = (int) config('subscriptions.trial_duration_months', 3);
        $gracePeriodDays = (int) config('subscriptions.grace_period_days', 3);

        if ($durationMonths < 1 || $gracePeriodDays < 0) {
            throw new InvalidArgumentException('Subscription trial configuration is invalid.');
        }

        return DB::transaction(function () use ($shop, $durationMonths, $gracePeriodDays): Subscription {
            $lockedShop = Shop::query()->whereKey($shop->getKey())->lockForUpdate()->firstOrFail();

            $existingTrial = Subscription::query()
                ->where('shop_id', $lockedShop->getKey())
                ->where('status', Subscription::STATUS_TRIAL)
                ->latest('id')
                ->first();

            if ($existingTrial) {
                return $existingTrial;
            }

            $plan = SubscriptionPlan::query()
                ->where('slug', 'free-trial')
                ->where('is_active', true)
                ->firstOrFail();

            $startsAt = Carbon::now($lockedShop->timezone ?: config('app.timezone'));
            $trialEndsAt = $startsAt->copy()->addMonthsNoOverflow($durationMonths);

            return Subscription::query()->create([
                'shop_id' => $lockedShop->getKey(),
                'subscription_plan_id' => $plan->getKey(),
                'billing_interval' => Subscription::BILLING_INTERVAL_TRIAL,
                'status' => Subscription::STATUS_TRIAL,
                'starts_at' => $startsAt,
                'ends_at' => $trialEndsAt,
                'trial_ends_at' => $trialEndsAt,
                'grace_ends_at' => $trialEndsAt->copy()->addDays($gracePeriodDays),
            ]);
        });
    }
}
