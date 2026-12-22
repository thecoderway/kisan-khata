@extends('admin.layout')
@section('title', $plan->exists ? 'प्लान संपादित करें' : 'नया प्लान')
@section('page-title', 'सब्सक्रिप्शन प्लान')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading">
                <div><span class="admin-eyebrow">SUBSCRIPTION MANAGEMENT</span><h1>{{ $plan->exists ? 'प्लान संपादित करें' : 'नया प्लान' }}</h1><p>कीमत या सुविधाएँ तय न हों तो खाली छोड़ें।</p></div>
                <a class="btn admin-button admin-button-secondary" href="{{ route('admin.subscription-plans.index') }}"><i class="ti ti-arrow-left me-1"></i> वापस</a>
            </div>
            @if ($errors->any())<div class="alert alert-danger" role="alert"><strong>कृपया नीचे दी गई गलतियाँ ठीक करें।</strong><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <form class="admin-card admin-card-body" method="POST" action="{{ $plan->exists ? route('admin.subscription-plans.update', $plan) : route('admin.subscription-plans.store') }}">
                @csrf
                @if ($plan->exists) @method('PUT') @endif
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="name">प्लान का नाम *</label><input class="form-control" id="name" name="name" required maxlength="120" value="{{ old('name', $plan->name) }}">@error('name')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="slug">Slug *</label><input class="form-control" id="slug" name="slug" required maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('slug', $plan->slug) }}" @disabled($plan->slug === 'free-trial')>@if ($plan->slug === 'free-trial')<input type="hidden" name="slug" value="free-trial"><small class="text-secondary">Free Trial slug स्थिर है।</small>@endif @error('slug')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><label class="form-label" for="description">विवरण</label><textarea class="form-control" id="description" name="description" rows="2" maxlength="2000">{{ old('description', $plan->description) }}</textarea>@error('description')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="monthly_price">मासिक कीमत (₹)</label><input class="form-control" id="monthly_price" name="monthly_price" type="number" min="0" step="0.01" value="{{ old('monthly_price', $plan->monthly_price) }}" placeholder="अभी तय नहीं"><small class="text-secondary">खाली छोड़ने पर कीमत निर्धारित नहीं मानी जाएगी।</small>@error('monthly_price')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="annual_price">वार्षिक कीमत (₹)</label><input class="form-control" id="annual_price" name="annual_price" type="number" min="0" step="0.01" value="{{ old('annual_price', $plan->annual_price) }}" placeholder="अभी तय नहीं">@error('annual_price')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="trial_duration_months">Trial अवधि (महीने)</label><input class="form-control" id="trial_duration_months" name="trial_duration_months" type="number" min="1" max="36" value="{{ old('trial_duration_months', $plan->trial_duration_months) }}" placeholder="कॉन्फ़िगरेशन का default">@error('trial_duration_months')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="sort_order">दिखाने का क्रम</label><input class="form-control" id="sort_order" name="sort_order" type="number" min="0" max="65535" required value="{{ old('sort_order', $plan->sort_order ?? 0) }}">@error('sort_order')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><label class="form-label" for="limits_json">सीमाएँ (JSON object)</label><textarea class="form-control font-monospace" id="limits_json" name="limits_json" rows="4" placeholder='{"users": 5, "products": 1000}'>{{ old('limits_json', $plan->limits_json ? json_encode($plan->limits_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea><small class="text-secondary">केवल key-value scalar values; कोई nested array/object नहीं। अभी तय न हों तो खाली रखें।</small>@error('limits_json')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><label class="form-label" for="features_json">सुविधाएँ (JSON object)</label><textarea class="form-control font-monospace" id="features_json" name="features_json" rows="4" placeholder='{"reports": true, "export": true}'>{{ old('features_json', $plan->features_json ? json_encode($plan->features_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea><small class="text-secondary">केवल key-value scalar values; कोई nested array/object नहीं।</small>@error('features_json')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><input type="hidden" name="is_active" value="0"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan->exists ? $plan->is_active : true))><span class="form-check-label">प्लान सक्रिय रखें</span></label>@error('is_active')<div class="text-danger small">{{ $message }}</div>@enderror</div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-4"><button class="btn admin-button admin-button-primary" type="submit"><i class="ti ti-device-floppy me-1"></i> सेव करें</button><a class="btn admin-button admin-button-secondary" href="{{ route('admin.subscription-plans.index') }}">रद्द करें</a></div>
            </form>
        </main>
    </div>
</div>
@endsection