<?php

namespace App\Modules\Subscriptions\Presentation\Controllers\Web;

use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Modules\Subscriptions\Application\SubmitSubscriptionPayment;
use App\Tenancy\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionPaymentController
{
    public function store(Request $request, CurrentShop $currentShop, SubmitSubscriptionPayment $submit): RedirectResponse
    {
        abort_unless($request->user()?->role === User::ROLE_OWNER, 403);

        $request->merge(['utr' => strtoupper(trim((string) $request->input('utr')))]);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'billing_interval' => ['required', Rule::in(['monthly', 'annual'])],
            'utr' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9]{8,64}$/', Rule::unique('subscription_payments', 'utr')],
            'screenshot' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'utr.regex' => 'UTR में 8 से 64 अक्षर या अंक होने चाहिए।',
            'screenshot.image' => 'कृपया भुगतान का सही screenshot अपलोड करें।',
            'screenshot.max' => 'Screenshot का आकार 5 MB से कम होना चाहिए।',
        ]);

        $payment = $submit->handle(
            $currentShop->require(),
            (int) $data['plan_id'],
            $data['billing_interval'],
            strtoupper($data['utr']),
            $request->file('screenshot'),
        );

        return redirect()->route('subscription.index')->with('status', 'भुगतान की जानकारी जमा हो गई है। सत्यापन के बाद सब्सक्रिप्शन अपडेट होगा।');
    }
}
