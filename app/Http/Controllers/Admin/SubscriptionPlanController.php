<?php

namespace App\Http\Controllers\Admin;

use App\\Models\\PlatformSubscriptionSetting;\nuse App\\Models\\SubscriptionPlan;
use App\Support\PlatformAdminAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use stdClass;

class SubscriptionPlanController
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));

        $plans = SubscriptionPlan::query()
            ->withCount('subscriptions')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('slug', 'like', '%'.$search.'%')))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.subscription-plans.index', [
            'plans' => $plans,
            'search' => $search,
            'status' => $filters['status'] ?? '',
            'totalPlans' => SubscriptionPlan::query()->count(),
            'activePlans' => SubscriptionPlan::query()->where('is_active', true)->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.subscription-plans.form', ['plan' => new SubscriptionPlan]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $plan = DB::transaction(fn () => SubscriptionPlan::query()->create($this->castJsonFields($data)));

        PlatformAdminAudit::record($request, 'subscription_plan.created', $request->user('admin')?->getKey(), [
            'plan_id' => $plan->getKey(),
            'changed_fields' => array_values(array_keys($data)),
        ]);

        return redirect()->route('admin.subscription-plans.index')->with('status', 'Subscription plan बनाया गया।');
    }

    public function edit(SubscriptionPlan $subscriptionPlan): View
    {
        return view('admin.subscription-plans.form', ['plan' => $subscriptionPlan]);
    }

    public function update(Request $request, SubscriptionPlan $subscriptionPlan): RedirectResponse
    {
        $data = $this->validatedData($request, $subscriptionPlan);
        $changedFields = collect($data)
            ->filter(fn ($value, $key) => $subscriptionPlan->getAttribute($key) != $value)
            ->keys()
            ->values()
            ->all();

        DB::transaction(function () use ($subscriptionPlan, $data): void {\n            $plan = SubscriptionPlan::query()->lockForUpdate()->findOrFail($subscriptionPlan->getKey());\n\n            if (! $data['is_active'] && PlatformSubscriptionSetting::query()->where('default_subscription_plan_id', $plan->getKey())->exists()) {\n                throw ValidationException::withMessages([\n                    'is_active' => 'पहले किसी दूसरे सक्रिय प्लान को Default Plan चुनें, फिर इस प्लान को निष्क्रिय करें।',\n                ]);\n            }\n\n            $plan->fill($this->castJsonFields($data));\n            $plan->save();\n        });

        PlatformAdminAudit::record($request, 'subscription_plan.updated', $request->user('admin')?->getKey(), [
            'plan_id' => $subscriptionPlan->getKey(),
            'changed_fields' => $changedFields,
        ]);

        return redirect()->route('admin.subscription-plans.index')->with('status', 'Subscription plan अपडेट किया गया।');
    }

    public function toggleActive(Request $request, SubscriptionPlan $subscriptionPlan): RedirectResponse
    {
        $updated = DB::transaction(function () use ($subscriptionPlan): bool {
            $plan = SubscriptionPlan::query()->lockForUpdate()->findOrFail($subscriptionPlan->getKey());
            $nextState = ! $plan->is_active;

            if (! $nextState && PlatformSubscriptionSetting::query()->where('default_subscription_plan_id', $plan->getKey())->exists()) {\n                throw ValidationException::withMessages([\n                    'plan' => 'पहले किसी दूसरे सक्रिय प्लान को Default Plan चुनें, फिर इस प्लान को निष्क्रिय करें।',\n                ]);\n            }

            $plan->forceFill(['is_active' => $nextState])->save();

            return $nextState;
        });

        PlatformAdminAudit::record($request, $updated ? 'subscription_plan.activated' : 'subscription_plan.deactivated', $request->user('admin')?->getKey(), [
            'plan_id' => $subscriptionPlan->getKey(),
        ]);

        return back()->with('status', $updated ? 'Plan सक्रिय किया गया।' : 'Plan निष्क्रिय किया गया।');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?SubscriptionPlan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('subscription_plans', 'slug')->ignore($plan?->getKey())],
            'description' => ['nullable', 'string', 'max:2000'],
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'annual_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'trial_duration_months' => ['nullable', 'integer', 'min:1', 'max:36'],
            'limits_json' => ['nullable', 'string', 'max:10000'],
            'features_json' => ['nullable', 'string', 'max:10000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);

        if ($plan?->slug === 'free-trial' && $data['slug'] !== 'free-trial') {
            throw ValidationException::withMessages(['slug' => 'Free Trial plan का slug बदला नहीं जा सकता।']);
        }

        foreach (['limits_json', 'features_json'] as $field) {
            $data[$field] = $this->decodeJsonObject($data[$field] ?? null, $field);
        }

        return $data;
    }

    private function decodeJsonObject(?string $json, string $field): ?array
    {
        if ($json === null || trim($json) === '') {
            return null;
        }

        try {
            $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages([$field => 'मान्य JSON object दर्ज करें।']);
        }

        if (! $decoded instanceof stdClass) {
            throw ValidationException::withMessages([$field => 'JSON की शुरुआत object से होनी चाहिए, array या scalar से नहीं।']);
        }

        foreach ($decoded as $value) {
            if (! is_scalar($value) && $value !== null) {
                throw ValidationException::withMessages([$field => 'JSON object में केवल scalar values रखें; nested objects या arrays मान्य नहीं हैं।']);
            }
        }

        return (array) $decoded;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function castJsonFields(array $data): array
    {
        return $data;
    }
}
