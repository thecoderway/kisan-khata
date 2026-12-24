<?php

namespace App\Http\Controllers\Admin;

use App\Models\PlatformSubscriptionSetting;
use App\Models\SubscriptionPlan;
use App\Support\PlatformAdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformSubscriptionSettingController
{
    public function edit(): View
    {
        return view('admin.subscription-settings.edit', [
            'settings' => PlatformSubscriptionSetting::query()->first(),
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'trial_duration_unit' => ['required', Rule::in(['months', 'days'])],
            'trial_duration_value' => ['required', 'integer', 'min:0', 'max:3650'],
        ]);

        if ($data['trial_duration_unit'] === 'months' && $data['trial_duration_value'] > 36) {
            throw ValidationException::withMessages([
                'trial_duration_value' => 'महीनों में Trial अवधि अधिकतम 36 महीने हो सकती है।',
            ]);
        }

        $settings = DB::transaction(function () use ($data, $request): PlatformSubscriptionSetting {
            $plan = SubscriptionPlan::query()
                ->whereKey($data['default_subscription_plan_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $plan) {
                throw ValidationException::withMessages([
                    'default_subscription_plan_id' => 'केवल सक्रिय प्लान को Default Plan बनाया जा सकता है।',
                ]);
            }

            $settings = PlatformSubscriptionSetting::query()->lockForUpdate()->first();

            if (! $settings) {
                $settings = new PlatformSubscriptionSetting;
            }

            $settings->fill([
                ...$data,
                'updated_by' => $request->user('admin')?->getKey(),
            ]);
            $settings->save();

            return $settings;
        });

        PlatformAdminAudit::record($request, 'subscription_settings.updated', $request->user('admin')?->getKey(), [
            'default_subscription_plan_id' => $settings->default_subscription_plan_id,
            'trial_duration_unit' => $settings->trial_duration_unit,
            'trial_duration_value' => $settings->trial_duration_value,
        ]);

        return redirect()->route('admin.subscription-settings.edit')->with('status', 'Subscription settings अपडेट हो गई हैं।');
    }
}
