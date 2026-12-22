@extends('admin.layout')
@section('title', 'सब्सक्रिप्शन प्लान')
@section('page-title', 'सब्सक्रिप्शन प्लान')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading">
                <div><span class="admin-eyebrow">SUBSCRIPTION MANAGEMENT</span><h1>सब्सक्रिप्शन प्लान</h1><p>दुकानों के लिए उपलब्ध प्लान और उनकी सेटिंग प्रबंधित करें।</p></div>
                <a class="btn admin-button admin-button-primary" href="{{ route('admin.subscription-plans.create') }}"><i class="ti ti-plus me-1"></i> नया प्लान</a>
            </div>
            @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            <section class="admin-stat-grid" aria-label="Plan summary">
                <div class="admin-stat-card"><span>कुल प्लान</span><strong>{{ number_format($totalPlans) }}</strong></div>
                <div class="admin-stat-card"><span>सक्रिय प्लान</span><strong>{{ number_format($activePlans) }}</strong></div>
                <div class="admin-stat-card"><span>दिखाए गए प्लान</span><strong>{{ number_format($plans->total()) }}</strong></div>
            </section>
            <section class="admin-card">
                <form class="admin-toolbar" method="GET" action="{{ route('admin.subscription-plans.index') }}" data-admin-auto-filters>
                    <label class="admin-filter-search"><span>प्लान खोजें</span><input class="form-control" type="search" name="search" value="{{ $search }}" placeholder="नाम या slug खोजें" aria-label="प्लान खोजें"></label>
                    <label class="admin-filter-status"><span>स्थिति</span><select class="form-select" name="status" aria-label="प्लान की स्थिति"><option value="">सभी</option><option value="active" @selected($status === 'active')>सक्रिय</option><option value="inactive" @selected($status === 'inactive')>निष्क्रिय</option></select></label>
                    @if ($search !== '' || $status !== '')<a class="admin-link admin-filter-reset" href="{{ route('admin.subscription-plans.index') }}">रीसेट</a>@endif
                </form>
                <div class="admin-table-wrap">
                    <table class="table table-vcenter admin-table">
                        <thead><tr><th>प्लान</th><th>मासिक शुल्क</th><th>वार्षिक शुल्क</th><th>Trial अवधि</th><th>दुकानें</th><th>स्थिति</th><th>क्रम</th><th>कार्य</th></tr></thead>
                        <tbody>
                        @forelse ($plans as $plan)
                            <tr>
                                <td><strong>{{ $plan->name }}</strong><div class="admin-subtle">{{ $plan->slug }}</div></td>
                                <td>{{ $plan->monthly_price !== null ? '₹'.number_format((float) $plan->monthly_price, 2) : 'निर्धारित नहीं' }}</td>
                                <td>{{ $plan->annual_price !== null ? '₹'.number_format((float) $plan->annual_price, 2) : 'निर्धारित नहीं' }}</td>
                                <td>{{ $plan->trial_duration_months ? $plan->trial_duration_months.' महीने' : 'डिफ़ॉल्ट / लागू नहीं' }}</td>
                                <td>{{ number_format($plan->subscriptions_count) }}</td>
                                <td><span class="admin-pill {{ $plan->is_active ? 'active' : '' }}">{{ $plan->is_active ? 'सक्रिय' : 'निष्क्रिय' }}</span></td>
                                <td>{{ $plan->sort_order }}</td>
                                <td><div class="d-flex flex-wrap gap-2"><a class="btn admin-button admin-button-secondary btn-sm" href="{{ route('admin.subscription-plans.edit', $plan) }}">संपादित करें</a><form method="POST" action="{{ route('admin.subscription-plans.toggle-active', $plan) }}">@csrf @method('PATCH')<button class="btn admin-button admin-button-secondary btn-sm" type="submit" @disabled($plan->slug === 'free-trial' && $plan->is_active)> {{ $plan->is_active ? 'निष्क्रिय करें' : 'सक्रिय करें' }} </button></form></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="admin-empty">कोई प्लान नहीं मिला।</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="admin-pagination">{{ $plans->links() }}</div>
            </section>
        </main>
    </div>
</div>
@endsection