@extends('layouts.app')

@section('title', 'सब्सक्रिप्शन और प्लान')
@section('page-title', 'सब्सक्रिप्शन और प्लान')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">YOUR SUBSCRIPTION</span>
            <h1>सब्सक्रिप्शन और प्लान</h1>
            <p>अपनी दुकान का मौजूदा प्लान देखें और उपलब्ध प्लान की तुलना करें।</p>
        </div>
    </div>

    <section class="content-card mb-4" aria-labelledby="current-subscription-heading">
        <div class="content-card-header">
            <div>
                <h2 id="current-subscription-heading">आपका मौजूदा प्लान</h2>
                <p>आपकी दुकान की वर्तमान सब्सक्रिप्शन जानकारी।</p>
            </div>
            @if ($subscription)
                <span class="status-pill">{{ $statusLabels[$subscription->status] ?? $subscription->status }}</span>
            @endif
        </div>
        <div class="p-3 p-md-4">
            @if ($subscription)
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                    <div>
                        <h3 class="h2 mb-1">{{ $subscription->plan?->name ?? 'प्लान उपलब्ध नहीं' }}</h3>
                        <p class="text-secondary mb-0">
                            {{ $subscription->billing_interval === 'trial' ? 'मुफ़्त ट्रायल' : ($subscription->billing_interval === 'annual' ? 'वार्षिक प्लान' : 'मासिक प्लान') }}
                        </p>
                    </div>
                    <div class="text-md-end">
                        <div class="text-secondary small">शुरू होने की तारीख</div>
                        <strong>{{ $subscription->starts_at?->format('d-m-Y') ?? '—' }}</strong>
                    </div>
                </div>
                <div class="row g-3 mt-2">
                    @if ($subscription->trial_ends_at)
                        <div class="col-12 col-sm-6 col-lg-4"><div class="rounded border p-3 h-100"><div class="text-secondary small">ट्रायल समाप्ति</div><strong>{{ $subscription->trial_ends_at->format('d-m-Y') }}</strong></div></div>
                    @endif
                    @if ($subscription->ends_at)
                        <div class="col-12 col-sm-6 col-lg-4"><div class="rounded border p-3 h-100"><div class="text-secondary small">प्लान समाप्ति</div><strong>{{ $subscription->ends_at->format('d-m-Y') }}</strong></div></div>
                    @endif
                    @if ($subscription->grace_ends_at)
                        <div class="col-12 col-sm-6 col-lg-4"><div class="rounded border p-3 h-100"><div class="text-secondary small">Grace period समाप्ति</div><strong>{{ $subscription->grace_ends_at->format('d-m-Y') }}</strong></div></div>
                    @endif
                </div>
            @else
                <div class="empty-state py-4"><i class="ti ti-calendar-off"></i><h3>अभी कोई सब्सक्रिप्शन जानकारी उपलब्ध नहीं है</h3><p>आपकी दुकान के लिए सब्सक्रिप्शन रिकॉर्ड नहीं मिला। सहायता के लिए संपर्क करें।</p></div>
            @endif
        </div>
    </section>

    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
        <div><h2 class="h3 mb-1">उपलब्ध प्लान</h2><p class="text-secondary small mb-0">अपनी दुकान की जरूरत के अनुसार प्लान की सुविधाएँ और कीमत देखें।</p></div>
        <div class="btn-group" role="group" aria-label="बिलिंग अवधि">
            <a href="{{ route('subscription.index', array_filter(['billing' => 'monthly', 'plan' => $selectedPlan?->slug])) }}" class="btn btn-sm {{ $billingInterval === 'monthly' ? 'btn-success' : 'btn-outline-secondary' }}" @if ($billingInterval === 'monthly') aria-current="true" @endif>मासिक</a>
            <a href="{{ route('subscription.index', array_filter(['billing' => 'annual', 'plan' => $selectedPlan?->slug])) }}" class="btn btn-sm {{ $billingInterval === 'annual' ? 'btn-success' : 'btn-outline-secondary' }}" @if ($billingInterval === 'annual') aria-current="true" @endif>वार्षिक</a>
        </div>
    </div>

    @if ($selectedPlan)
        <div class="alert alert-info" role="status"><i class="ti ti-info-circle me-1"></i>आपने <strong>{{ $selectedPlan->name }}</strong> प्लान का {{ $billingInterval === 'annual' ? 'वार्षिक' : 'मासिक' }} विकल्प चुना है। यह केवल चयन है; अभी कोई भुगतान या सब्सक्रिप्शन बदलाव नहीं हुआ है।</div>
    @endif

    <div class="row row-cards">
        @forelse ($plans as $plan)
            @php
                $price = $billingInterval === 'annual' ? $plan->annual_price : $plan->monthly_price;
                $isSelected = $selectedPlan?->is($plan) ?? false;
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <article class="card h-100 {{ $isSelected ? 'border-success' : '' }}">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-start justify-content-between gap-2"><h3 class="card-title mb-1">{{ $plan->name }}</h3>@if ($isSelected)<span class="badge bg-success-lt">चुना गया</span>@endif</div>
                        @if ($plan->description)<p class="text-secondary small">{{ $plan->description }}</p>@endif
                        <div class="my-3">
                            @if ($price !== null)
                                <div class="h1 mb-0">₹{{ number_format((float) $price, 2) }}</div><div class="text-secondary small">{{ $billingInterval === 'annual' ? 'प्रति वर्ष' : 'प्रति महीना' }}</div>
                            @else
                                <div class="h3 mb-0">कीमत तय नहीं</div><div class="text-secondary small">इस अवधि की कीमत अभी उपलब्ध नहीं है।</div>
                            @endif
                        </div>
                        @if (is_array($plan->limits_json) && count($plan->limits_json))
                            <div class="border-top pt-3 mt-1"><div class="fw-semibold small mb-2">प्लान की सीमाएँ</div><ul class="list-unstyled small text-secondary mb-0">@foreach ($plan->limits_json as $limit => $value)<li class="mb-1">{{ \Illuminate\Support\Str::headline((string) $limit) }}: {{ is_bool($value) ? ($value ? 'हाँ' : 'नहीं') : $value }}</li>@endforeach</ul></div>
                        @endif
                        @if (is_array($plan->features_json) && count($plan->features_json))
                            <div class="border-top pt-3 mt-3"><div class="fw-semibold small mb-2">शामिल सुविधाएँ</div><ul class="list-unstyled small mb-0">@foreach ($plan->features_json as $feature => $enabled)@if ($enabled)<li class="mb-2"><i class="ti ti-check text-success me-1"></i>{{ \Illuminate\Support\Str::headline((string) $feature) }}@if (! is_bool($enabled) && $enabled !== true): {{ $enabled }}@endif</li>@endif @endforeach</ul></div>
                        @endif
                        <div class="mt-auto pt-4">
                            @if ($isSelected)<button type="button" class="btn btn-success w-100" disabled>यह प्लान चुना गया है</button>
                            @else<a class="btn btn-outline-success w-100" href="{{ route('subscription.index', ['billing' => $billingInterval, 'plan' => $plan->slug]) }}">यह प्लान चुनें</a>@endif
                        </div>
                    </div>
                </article>
            </div>
        @empty
            <div class="col-12"><div class="empty-state content-card"><i class="ti ti-packages"></i><h3>अभी कोई प्लान उपलब्ध नहीं है</h3><p>फिलहाल कोई सक्रिय प्लान प्रकाशित नहीं है। बाद में फिर देखें या सहायता से संपर्क करें।</p></div></div>
        @endforelse
    </div>
    <p class="text-secondary small mt-4 mb-0"><i class="ti ti-shield-check me-1"></i>प्लान चुनने से अभी भुगतान, renewal या मौजूदा सब्सक्रिप्शन में कोई बदलाव नहीं होता।</p>
@endsection
