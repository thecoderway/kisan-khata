<?php

namespace App\Modules\Subscriptions\Application;

use App\Models\PlatformSubscriptionSetting;
use App\Models\Shop;
use App\Models\Subscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StartShopTrial
{
    public function for(Shop $shop): Subscription
    {
        return DB::transaction(function () use ($shop): Subscription {
            $lockedShop = Shop::query()->whereKey($shop->getKey())->lockForUpdate()->firstOrFail();

            $existingSubscription = Subscription::query()
                ->where('shop_id', $lockedShop->getKey())
                ->latest('id')
                ->first();

            if ($existingSubscription) {
                return $existingSubscription;
            }

            $settings = PlatformSubscriptionSetting::query()->with('defaultPlan')->first();
            $plan = $settings?->defaultPlan;

            if (! $plan || ! $plan->is_active) {
                throw ValidationException::withMessages([
                    'subscription' => 'नया खाता बनाने से पहले Super Admin को एक सक्रिय Default Plan चुनना होगा।',
                ]);
            }

            $timezone = $lockedShop->timezone ?: config('app.timezone');
            $startsAt = Carbon::now($timezone);
            $alreadyUsedTrial = $lockedShop->free_trial_started_at !== null;
            $duration = (int) ($settings->trial_duration_value ?? 0);
            $unit = $settings->trial_duration_unit ?? 'months';

            $trialEndsAt = $startsAt->copy();

            if (! $alreadyUsedTrial && $duration > 0) {
                $trialEndsAt = $unit === 'days'
                    ? $trialEndsAt->addDays($duration)
                    : $trialEndsAt->addMonthsNoOverflow($duration);
            }

            $hasTrial = ! $alreadyUsedTrial && $duration > 0;

            if (! $alreadyUsedTrial) {
                $lockedShop->forceFill(['free_trial_started_at' => $startsAt->copy()->utc()])->save();
            }

            return Subscription::query()->create([
                'shop_id' => $lockedShop->getKey(),
                'subscription_plan_id' => $plan->getKey(),
                'billing_interval' => Subscription::BILLING_INTERVAL_TRIAL,
                'status' => $hasTrial ? Subscription::STATUS_TRIAL : Subscription::STATUS_EXPIRED,
                'starts_at' => $startsAt->copy()->utc(),
                'ends_at' => $trialEndsAt->copy()->utc(),
                'trial_ends_at' => $trialEndsAt->copy()->utc(),
                'grace_ends_at' => null,
            ]);
        });
    }
}
