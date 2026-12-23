<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use App\Tenancy\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class EnforceSubscriptionAccess
{
    public function __construct(private readonly CurrentShop $currentShop) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('subscription.payments.store') && $request->isMethod('POST')) {
            return $next($request);
        }

        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $shop = $this->currentShop->require();
        $subscription = $shop->subscriptions()
            ->latest('starts_at')
            ->latest('id')
            ->first();

        // Shops created before subscription rollout may not have a subscription
        // record yet. Do not lock their existing workflows until a deliberate
        // legacy-shop entitlement/backfill policy is introduced.
        if ($subscription !== null && $this->allowsWrites($subscription, $shop->timezone ?: config('app.timezone')) === false) {
            abort(403, 'आपकी सदस्यता की grace अवधि समाप्त हो गई है। पुराना डेटा देखने और export करने के लिए उपलब्ध है। नया काम शुरू करने के लिए सदस्यता renew करें।');
        }

        return $next($request);
    }

    private function allowsWrites(Subscription $subscription, string $timezone): bool
    {
        if (in_array($subscription->status, [Subscription::STATUS_TRIAL, Subscription::STATUS_ACTIVE], true) === false) {
            return false;
        }

        $graceEndsAt = $subscription->grace_ends_at;

        if ($graceEndsAt === null) {
            $baseExpiry = $subscription->trial_ends_at ?: $subscription->ends_at;

            if ($baseExpiry === null) {
                return false;
            }

            $graceEndsAt = Carbon::parse($baseExpiry)->addDays((int) config('subscriptions.grace_period_days', 3));
        }

        return $graceEndsAt->greaterThan(now($timezone));
    }
}
