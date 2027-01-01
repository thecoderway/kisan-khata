<?php

namespace App\Modules\Subscriptions\Application;

use App\Models\Shop;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitSubscriptionPayment
{
    public function handle(
        Shop $shop,
        int $planId,
        string $billingInterval,
        string $utr,
        UploadedFile $screenshot,
    ): SubscriptionPayment {
        $path = null;

        try {
            return DB::transaction(function () use ($shop, $planId, $billingInterval, $utr, $screenshot, &$path): SubscriptionPayment {
                $lockedShop = Shop::query()->whereKey($shop->getKey())->lockForUpdate()->firstOrFail();

                $plan = SubscriptionPlan::query()
                    ->whereKey($planId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $plan) {
                    throw ValidationException::withMessages(['plan_id' => 'यह प्लान अब उपलब्ध नहीं है। कृपया पेज refresh करें।']);
                }

                $amount = $billingInterval === 'annual' ? $plan->annual_price : $plan->monthly_price;

                if ($amount === null || (float) $amount <= 0) {
                    throw ValidationException::withMessages(['plan_id' => 'इस प्लान की चुनी गई अवधि की कीमत अभी उपलब्ध नहीं है।']);
                }

                $hasSameActivePlan = $lockedShop->subscriptions()
                    ->where('status', Subscription::STATUS_ACTIVE)
                    ->where('subscription_plan_id', $plan->getKey())
                    ->exists();

                if ($hasSameActivePlan) {
                    throw ValidationException::withMessages(['payment' => 'यह प्लान आपकी दुकान पर पहले से सक्रिय है। इसकी दोबारा payment जमा करने की जरूरत नहीं है।']);
                }

                $hasPendingPayment = SubscriptionPayment::query()
                    ->where('shop_id', $lockedShop->getKey())
                    ->where('status', SubscriptionPayment::STATUS_PENDING)
                    ->exists();

                if ($hasPendingPayment) {
                    throw ValidationException::withMessages(['payment' => 'आपकी दुकान का एक भुगतान पहले से जाँच के लिए लंबित है। पहले उसकी स्थिति देखें।']);
                }

                $path = $screenshot->store('subscription-payments/'.$lockedShop->getKey(), 'tenant_private');

                if (! is_string($path) || $path === '') {
                    throw ValidationException::withMessages([
                        'screenshot' => 'भुगतान का स्क्रीनशॉट सुरक्षित नहीं हो सका। कृपया दोबारा प्रयास करें।',
                    ]);
                }

                return SubscriptionPayment::query()->create([
                    'shop_id' => $lockedShop->getKey(),
                    'subscription_plan_id' => $plan->getKey(),
                    'billing_interval' => $billingInterval,
                    'amount' => $amount,
                    'currency' => 'INR',
                    'utr' => $utr,
                    'screenshot_path' => $path,
                    'status' => SubscriptionPayment::STATUS_PENDING,
                    'submitted_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($path) {
                try {
                    Storage::disk('tenant_private')->delete($path);
                } catch (Throwable) {
                    // Preserve the original transaction exception.
                }
            }

            throw $exception;
        }
    }
}
