<?php

namespace App\Modules\Subscriptions\Presentation\Controllers\Web;

use App\Models\PlatformPaymentSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Tenancy\CurrentShop;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionPlanController
{
    public function index(Request $request, CurrentShop $currentShop): View
    {
        abort_unless($request->user()?->role === User::ROLE_OWNER, 403);

        $shop = $currentShop->require();
        $billingInterval = $request->query('billing') === 'annual' ? 'annual' : 'monthly';

        $subscription = $shop->subscriptions()
            ->with('plan')
            ->latest('starts_at')
            ->latest('id')
            ->first();

        $plans = SubscriptionPlan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $selectedPlan = $plans->firstWhere('slug', $request->query('plan'));
        $selectedPlanIsCurrentActive = $subscription?->status === Subscription::STATUS_ACTIVE
            && $selectedPlan?->is($subscription->plan);

        return view('subscriptions.index', [
            'subscription' => $subscription,
            'paymentSettings' => PlatformPaymentSetting::query()->where('is_enabled', true)->first(),
            'payments' => $shop->subscriptionPayments()->with('plan')->latest('submitted_at')->paginate(10),
            'plans' => $plans,
            'billingInterval' => $billingInterval,
            'selectedPlan' => $selectedPlan,
            'selectedPlanIsCurrentActive' => $selectedPlanIsCurrentActive,
            'statusLabels' => [
                Subscription::STATUS_TRIAL => 'मुफ़्त ट्रायल',
                Subscription::STATUS_ACTIVE => 'सक्रिय',
                Subscription::STATUS_EXPIRED => 'समाप्त',
                Subscription::STATUS_CANCELLED => 'रद्द',
            ],
        ]);
    }
}
