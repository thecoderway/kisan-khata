<?php

namespace App\Modules\Subscriptions\Application;

use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Illuminate\Validation\ValidationException;

class ApproveSubscriptionPayment
{
    public function handle(int $paymentId, int $reviewerId): SubscriptionPayment
    {
        return DB::transaction(function () use ($paymentId, $reviewerId): SubscriptionPayment {
            $payment = SubscriptionPayment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();

            if ($payment->status !== SubscriptionPayment::STATUS_PENDING) {
                throw ValidationException::withMessages(['payment' => 'इस भुगतान की समीक्षा पहले ही हो चुकी है।']);
            }

            $shop = Shop::query()->whereKey($payment->shop_id)->lockForUpdate()->firstOrFail();
            $latest = Subscription::query()
                ->where('shop_id', $shop->getKey())
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $timezone = $shop->timezone ?: config('app.timezone');
            $now = Carbon::now($timezone);
            $startsAt = $now->copy();

            if (
                $latest
                && $latest->status === Subscription::STATUS_ACTIVE
                && $latest->ends_at
                && $latest->ends_at->greaterThan($now)
            ) {
                $startsAt = $latest->ends_at->copy()->timezone($timezone);
            }

            if ($latest && $latest->status === Subscription::STATUS_TRIAL) {
                $latest->forceFill([
                    'status' => Subscription::STATUS_EXPIRED,
                    'ends_at' => $now->copy()->utc(),
                    'grace_ends_at' => $now->copy()->utc(),
                ])->save();
            }

            $gracePeriodDays = (int) config('subscriptions.grace_period_days', 3);

            if ($gracePeriodDays < 0) {
                throw new InvalidArgumentException('Subscription grace period configuration is invalid.');
            }

            $endsAt = $payment->billing_interval === Subscription::BILLING_INTERVAL_ANNUAL
                ? $startsAt->copy()->addYearNoOverflow()
                : $startsAt->copy()->addMonthNoOverflow();

            Subscription::query()->create([
                'shop_id' => $shop->getKey(),
                'subscription_plan_id' => $payment->subscription_plan_id,
                'billing_interval' => $payment->billing_interval,
                'status' => Subscription::STATUS_ACTIVE,
                'starts_at' => $startsAt->copy()->utc(),
                'ends_at' => $endsAt->copy()->utc(),
                'trial_ends_at' => null,
                'grace_ends_at' => $endsAt->copy()->addDays($gracePeriodDays)->utc(),
            ]);

            $payment->forceFill([
                'status' => SubscriptionPayment::STATUS_APPROVED,
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();

            return $payment->fresh(['shop', 'plan', 'reviewer']);
        });
    }
}
