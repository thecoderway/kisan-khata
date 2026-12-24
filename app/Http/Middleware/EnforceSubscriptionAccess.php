<?php

namespace App\Http\Middleware;

use App\Models\Subscription;
use App\Models\User;
use App\Tenancy\CurrentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSubscriptionAccess
{
    public function __construct(private readonly CurrentShop $currentShop) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('subscription.payments.store') && $request->isMethod('POST')) {
            return $next($request);
        }

        $shop = $this->currentShop->require();
        $now = now($shop->timezone ?: config('app.timezone'))->utc();

        $subscription = $shop->subscriptions()
            ->where('starts_at', '<=', $now)
            ->latest('starts_at')
            ->latest('id')
            ->first();

        // Existing shops without any subscription retain the rollout compatibility policy.
        if ($subscription === null && ! $shop->subscriptions()->exists()) {
            return $next($request);
        }

        $validStatus = $subscription !== null && in_array($subscription->status, [
            Subscription::STATUS_TRIAL,
            Subscription::STATUS_ACTIVE,
        ], true);
        $notExpired = $subscription?->ends_at !== null
            && $subscription->ends_at->greaterThan($now);

        if ($validStatus && $notExpired) {
            return $next($request);
        }

        if (
            $request->user()?->role === User::ROLE_OWNER
            && ! $request->is('api/*')
            && ($request->routeIs('dashboard') || ! $request->isMethodSafe())
        ) {
            return redirect()->route('subscription.index')
                ->with('status', 'आपकी सदस्यता समाप्त हो गई है। नया प्लान चुनकर भुगतान जमा करें।');
        }

        // Safe requests remain available so owners can read and export historical data.
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        abort(403, 'आपकी सदस्यता समाप्त हो गई है। पुराना डेटा देखने और export करने के लिए उपलब्ध है। नया काम शुरू करने के लिए Owner से संपर्क करें।');
    }
}
