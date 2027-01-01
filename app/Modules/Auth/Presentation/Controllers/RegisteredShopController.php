<?php

namespace App\Modules\Auth\Presentation\Controllers;

use App\Models\PlatformSubscriptionSetting;
use App\Models\Shop;
use App\Models\User;
use App\Modules\Subscriptions\Application\StartShopTrial;
use App\Support\AuditRecordWriter;
use App\Tenancy\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisteredShopController
{
    public function create(): View
    {
        $settings = PlatformSubscriptionSetting::query()->with('defaultPlan')->first();
        $defaultPlan = $settings?->defaultPlan;

        if (! $defaultPlan?->is_active) {
            $defaultPlan = null;
        }

        return view('auth.register', [
            'defaultPlan' => $defaultPlan,
            'trialDurationValue' => (int) ($settings?->trial_duration_value ?? 0),
            'trialDurationUnit' => $settings?->trial_duration_unit ?? 'months',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'shop_name' => ['required', 'string', 'max:255'],
            'owner_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'mobile' => ['required', 'string', 'max:20', 'regex:/^[0-9+()\\-\\s]{8,20}$/', 'unique:users,mobile'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $shop = Shop::create([
                'name' => $validated['shop_name'],
                'owner_name' => $validated['owner_name'],
                'mobile' => $validated['mobile'],
                'email' => $validated['email'],
                'preferred_language' => 'hi',
                'timezone' => 'Asia/Kolkata',
            ]);

            $currentShop = app(CurrentShop::class);
            $currentShop->set($shop);

            try {
                app(StartShopTrial::class)->for($shop);

                $user = new User;
                $user->forceFill([
                    'shop_id' => $shop->id,
                    'name' => $validated['owner_name'],
                    'email' => $validated['email'],
                    'mobile' => $validated['mobile'],
                    'password' => $validated['password'],
                    'role' => User::ROLE_OWNER,
                    'preferred_language' => 'hi',
                    'is_active' => true,
                ]);
                $user->save();

                app(AuditRecordWriter::class)->createUserAuditLog([
                    'shop_id' => $shop->getKey(),
                    // The initial Owner is the actor for the self-registration event.
                    'actor_user_id' => $user->getKey(),
                    'target_user_id' => $user->getKey(),
                    'action' => 'user.created',
                    'old_values' => null,
                    'new_values' => json_encode([
                        'role' => $user->role,
                        'is_active' => $user->is_active,
                    ], JSON_THROW_ON_ERROR),
                    'reason' => 'Initial shop registration',
                    'created_at' => now(),
                ]);

                // Every shop starts with the approved zero-interest policy. Owners
                // can change it prospectively from Interest Settings.
                $policyId = DB::table('interest_policies')->insertGetId([
                    'shop_id' => $shop->getKey(),
                    'policy_code' => 'DEFAULT',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $effectiveFrom = now('Asia/Kolkata')->toDateString();
                $versionId = DB::table('interest_policy_versions')->insertGetId([
                    'shop_id' => $shop->getKey(),
                    'interest_policy_id' => $policyId,
                    'version_number' => 1,
                    'effective_from' => $effectiveFrom,
                    'effective_to' => null,
                    'monthly_rate_percent' => '0.00000000',
                    'grace_days' => 30,
                    'capitalization_enabled' => false,
                    'payment_waterfall' => 'PRINCIPAL_FIRST',
                    'annual_settlement_month_1' => 3,
                    'annual_settlement_day_1' => 30,
                    'annual_settlement_month_2' => 10,
                    'annual_settlement_day_2' => 30,
                    'created_by' => $user->getKey(),
                    'created_at' => now(),
                ]);

                app(AuditRecordWriter::class)->createAuditLog([
                    'shop_id' => $shop->getKey(),
                    'user_id' => $user->getKey(),
                    'action' => 'financial.shop_interest_policy_initialized',
                    'entity_type' => 'interest_policy_version',
                    'entity_id' => $versionId,
                    'reason' => 'Initial default policy created during shop registration',
                    'old_values' => null,
                    'new_values' => json_encode([
                        'policy_code' => 'DEFAULT',
                        'version_number' => 1,
                        'effective_from' => $effectiveFrom,
                        'monthly_rate_percent' => '0.00000000',
                        'grace_days' => 30,
                        'capitalization_enabled' => false,
                        'payment_waterfall' => 'PRINCIPAL_FIRST',
                        'annual_settlement_dates' => ['03-30', '10-30'],
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);


                return $user;
            } finally {
                $currentShop->clear();
            }
        });

        Auth::login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return redirect()->route('verification.notice')->with('status', 'खाता बन गया है। कृपया अपने ईमेल में भेजे गए लिंक से ईमेल सत्यापित करें।');
    }
}
