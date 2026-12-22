@extends('admin.layout')
@section('title', $shop->name)
@section('page-title', 'दुकान का विवरण')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading">
                <div><span class="admin-eyebrow">SHOP DETAILS · #{{ $shop->id }}</span><h1>{{ $shop->name }}</h1><p>दुकान की पंजीकरण जानकारी और उससे जुड़े यूज़र।</p></div>
                <a class="btn admin-button admin-button-secondary" href="{{ route('admin.shops.index') }}"><i class="ti ti-arrow-left me-1"></i> दुकानों की सूची</a>
            </div>
            <section class="admin-card admin-card-body">
                <div class="d-flex align-items-center justify-content-between gap-3 mb-4">
                    <h2 class="admin-section-title mb-0">दुकान की जानकारी</h2>
                    <span class="admin-pill {{ $shop->status }}">{{ match ($shop->status) {'active' => 'सक्रिय', 'suspended' => 'निलंबित', 'closed' => 'बंद', default => $shop->status} }}</span>
                </div>
                <div class="admin-detail-grid">
                    <div class="admin-detail-item"><span>मालिक</span><strong>{{ $shop->owner_name ?: '—' }}</strong></div>
                    <div class="admin-detail-item"><span>ईमेल</span><strong>{{ $shop->email ?: '—' }}</strong></div>
                    <div class="admin-detail-item"><span>मोबाइल</span><strong>{{ $shop->mobile ?: '—' }}</strong></div>
                    <div class="admin-detail-item"><span>गाँव / जिला</span><strong>{{ collect([$shop->village, $shop->district, $shop->state])->filter()->implode(', ') ?: '—' }}</strong></div>
                    <div class="admin-detail-item"><span>पंजीकरण</span><strong>{{ $shop->created_at?->format('d-m-Y H:i') ?? '—' }}</strong></div>
                    <div class="admin-detail-item"><span>पता</span><strong>{{ $shop->address ?: '—' }}</strong></div>
                </div>
            </section>
            <section class="admin-card mt-4">
                <div class="admin-card-body pb-2"><h2 class="admin-section-title">दुकान के यूज़र</h2></div>
                <div class="admin-table-wrap">
                    <table class="table table-vcenter admin-table">
                        <thead><tr><th>नाम</th><th>भूमिका</th><th>ईमेल</th><th>मोबाइल</th><th>ईमेल सत्यापन</th><th>खाता</th></tr></thead>
                        <tbody>
                        @forelse ($shop->users as $user)
                            <tr>
                                <td><strong>{{ $user->name }}</strong></td>
                                <td>{{ match ($user->role) {'owner' => 'मालिक', 'manager' => 'प्रबंधक', 'staff' => 'कर्मचारी', default => $user->role} }}</td>
                                <td>{{ $user->email ?: '—' }}</td><td>{{ $user->mobile ?: '—' }}</td>
                                <td>{{ $user->email_verified_at ? 'सत्यापित' : 'बाकी' }}</td>
                                <td><span class="admin-pill {{ $user->is_active ? 'active' : '' }}">{{ $user->is_active ? 'सक्रिय' : 'निष्क्रिय' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="admin-empty">कोई यूज़र नहीं मिला।</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="admin-mobile-user-list">
                    @forelse ($shop->users as $user)
                        <article class="admin-mobile-user-card">
                            <div class="admin-mobile-user-heading"><strong>{{ $user->name }}</strong><span class="admin-pill {{ $user->is_active ? 'active' : '' }}">{{ $user->is_active ? 'सक्रिय' : 'निष्क्रिय' }}</span></div>
                            <dl class="admin-mobile-shop-meta">
                                <div><dt>भूमिका</dt><dd>{{ match ($user->role) {'owner' => 'मालिक', 'manager' => 'प्रबंधक', 'staff' => 'कर्मचारी', default => $user->role} }}</dd></div>
                                <div><dt>ईमेल</dt><dd>{{ $user->email ?: '—' }}</dd></div>
                                <div><dt>मोबाइल</dt><dd>{{ $user->mobile ?: '—' }}</dd></div>
                                <div><dt>ईमेल सत्यापन</dt><dd>{{ $user->email_verified_at ? 'सत्यापित' : 'बाकी' }}</dd></div>
                            </dl>
                        </article>
                    @empty
                        <div class="admin-empty">कोई यूज़र नहीं मिला।</div>
                    @endforelse
                </div>
            </section>
        </main>
    </div>
</div>
@endsection