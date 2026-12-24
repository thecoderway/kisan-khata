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
        $subscription = $shop->subscriptions()
            ->latest('starts_at')
            ->latest('id')
            ->first();

        // Existing shops without a subscription retain the rollout compatibility policy.
        if ($subscription === null) {
            return $next($request);
        }

        $timezone = $shop->timezone ?: config('app.timezone');
        $validStatus = in_array($subscription->status, [
            Subscription::STATUS_TRIAL,
            Subscription::STATUS_ACTIVE,
        ], true);
        $hasStarted = $subscription->starts_at !== null
            && $subscription->starts_at->lessThanOrEqualTo(now($timezone)->utc());
        $notExpired = $subscription->ends_at !== null
            && $subscription->ends_at->greaterThan(now($timezone)->utc());

        if ($validStatus && $hasStarted && $notExpired) {
            return $next($request);
        }

        if (
            $request->user()?->role === User::ROLE_OWNER
            && $request->routeIs('dashboard')
            && ! $request->is('api/*')
        ) {
            return redirect()->route('subscription.index')
                ->with('status', 'आपकी सदस्यता समाप्त हो गई है। नया प्लान चुनकर भुगतान जमा करें।');
        }

        // Safe requests remain available so owners can read and export historical data.
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        if ($request->user()?->role === User::ROLE_OWNER && ! $request->is('api/*')) {\n            return redirect()->route('subscription.index')\n                ->with('status', 'आपकी सदस्यता समाप्त हो गई है। नया प्लान चुनकर भुगतान जमा करें।');\n        }\n\n        abort(403, 'आपकी सदस्यता समाप्त हो गई है। पुराना डेटा देखने और export करने के लिए उपलब्ध है। नया काम शुरू करने के लिए Owner से संपर्क करें।');
    }
}
