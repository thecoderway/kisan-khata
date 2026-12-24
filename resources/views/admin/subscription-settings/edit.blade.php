@extends('admin.layout')
@section('title', 'Subscription Settings')
@section('page-title', 'Subscription Settings')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading">
                <div><span class="admin-eyebrow">SUBSCRIPTION MANAGEMENT</span><h1>Subscription Settings</h1><p>नए दुकानदारों के लिए Default Plan और एक बार मिलने वाली Trial अवधि तय करें।</p></div>
                <a class="btn admin-button admin-button-secondary" href="{{ route('admin.subscription-plans.index') }}">प्लान सूची</a>
            </div>
            @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="alert alert-danger" role="alert"><strong>कृपया गलतियाँ ठीक करें।</strong><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <form class="admin-card admin-card-body" method="POST" action="{{ route('admin.subscription-settings.update') }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="default_subscription_plan_id">Default Plan *</label>
                        <select class="form-select" id="default_subscription_plan_id" name="default_subscription_plan_id" required>
                            <option value="">Default Plan चुनें</option>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}" @selected((string) old('default_subscription_plan_id', $settings?->default_subscription_plan_id) === (string) $plan->id)>{{ $plan->name }} ({{ $plan->slug }})</option>
                            @endforeach
                        </select>
                        <small class="text-secondary">Registration पर यही Plan अपने-आप लगेगा। दुकानदार Registration के समय इसे बदल नहीं सकेगा।</small>
                        @error('default_subscription_plan_id')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12"><hr><h2 class="h3">Global Free Trial</h2><p class="text-secondary mb-0">यह अवधि हर नई दुकान पर केवल एक बार लागू होगी। 0 चुनने पर कोई Trial नहीं मिलेगा।</p></div>
                    <div class="col-md-6">
                        <label class="form-label" for="trial_duration_value">Trial अवधि *</label>
                        <input class="form-control" id="trial_duration_value" name="trial_duration_value" type="number" min="0" max="3650" required value="{{ old('trial_duration_value', $settings?->trial_duration_value ?? 3) }}">
                        @error('trial_duration_value')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="trial_duration_unit">अवधि का प्रकार *</label>
                        <select class="form-select" id="trial_duration_unit" name="trial_duration_unit" required>
                            <option value="months" @selected(old('trial_duration_unit', $settings?->trial_duration_unit ?? 'months') === 'months')>महीने</option>
                            <option value="days" @selected(old('trial_duration_unit', $settings?->trial_duration_unit ?? 'months') === 'days')>दिन</option>
                        </select>
                        @error('trial_duration_unit')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-4"><button class="btn admin-button admin-button-primary" type="submit">सेटिंग सेव करें</button><a class="btn admin-button admin-button-secondary" href="{{ route('admin.subscription-plans.index') }}">रद्द करें</a></div>
            </form>
        </main>
    </div>
</div>
@endsection
