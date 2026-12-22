@extends('admin.layout')
@section('title', 'दुकानों की सूची')
@section('page-title', 'दुकानों की सूची')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading">
                <div><span class="admin-eyebrow">PLATFORM OVERVIEW</span><h1>दुकानों की सूची</h1><p>रजिस्टर्ड दुकानों और उनके खातों का अवलोकन।</p></div>
                <span class="admin-muted admin-total-shops">कुल {{ number_format($totalShops) }} दुकानें</span>
            </div>
            <section class="admin-stat-grid" aria-label="Shop summary">
                <div class="admin-stat-card"><span>कुल दुकानें</span><strong>{{ number_format($totalShops) }}</strong></div>
                <div class="admin-stat-card"><span>सक्रिय दुकानें</span><strong>{{ number_format($activeShops) }}</strong></div>
                <div class="admin-stat-card"><span>निलंबित दुकानें</span><strong>{{ number_format($suspendedShops) }}</strong></div>
            </section>
            <section class="admin-card">
                <form class="admin-toolbar" method="GET" action="{{ route('admin.shops.index') }}">
                    <label class="admin-filter-search"><span>दुकान खोजें</span><input class="form-control" type="search" name="search" value="{{ $search }}" placeholder="दुकान, मालिक, ईमेल या मोबाइल खोजें" aria-label="दुकान खोजें"></label>
                    <label class="admin-filter-status"><span>स्थिति</span><select class="form-select" name="status" aria-label="दुकान की स्थिति">
                        <option value="">सभी स्थितियाँ</option>
                        <option value="active" @selected($status === 'active')>सक्रिय</option>
                        <option value="suspended" @selected($status === 'suspended')>निलंबित</option>
                        <option value="closed" @selected($status === 'closed')>बंद</option>
                    </select></label>
                    <button class="admin-button" type="submit"><i class="ti ti-search me-1"></i> खोजें</button>
                    @if ($search !== '' || $status !== '') <a class="admin-link admin-filter-reset" href="{{ route('admin.shops.index') }}">रीसेट</a> @endif
                </form>
                <div class="admin-table-wrap">
                    <table class="table table-vcenter admin-table">
                        <thead><tr><th>दुकान</th><th>दुकान मालिक</th><th>ईमेल / मोबाइल</th><th>यूज़र</th><th>ईमेल सत्यापन</th><th>स्थिति</th><th>रजिस्ट्रेशन</th></tr></thead>
                        <tbody>
                        @forelse ($shops as $shop)
                            @php($owner = $shop->users->first())
                            <tr>
                                <td><a href="{{ route('admin.shops.show', $shop) }}">{{ $shop->name }}</a><div class="admin-subtle">#{{ $shop->id }}</div></td>
                                <td>{{ $shop->owner_name ?: ($owner?->name ?? '—') }}</td>
                                <td>{{ $shop->email ?: ($owner?->email ?? '—') }}<div class="admin-subtle">{{ $shop->mobile ?: ($owner?->mobile ?? '—') }}</div></td>
                                <td>{{ number_format($shop->users_count) }}</td>
                                <td>{{ $owner?->email_verified_at ? 'सत्यापित' : 'बाकी' }}</td>
                                <td><span class="admin-pill {{ $shop->status }}">{{ match ($shop->status) {'active' => 'सक्रिय', 'suspended' => 'निलंबित', 'closed' => 'बंद', default => $shop->status} }}</span></td>
                                <td>{{ $shop->created_at?->format('d-m-Y') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="admin-empty">कोई दुकान नहीं मिली।</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="admin-mobile-shop-list">
                    @forelse ($shops as $shop)
                        @php($owner = $shop->users->first())
                        <article class="admin-mobile-shop-card">
                            <div class="admin-mobile-shop-heading">
                                <div class="admin-mobile-shop-name"><a href="{{ route('admin.shops.show', $shop) }}">{{ $shop->name }}</a><span>#{{ $shop->id }}</span></div>
                                <span class="admin-pill {{ $shop->status }}">{{ match ($shop->status) {'active' => 'सक्रिय', 'suspended' => 'निलंबित', 'closed' => 'बंद', default => $shop->status} }}</span>
                            </div>
                            <dl class="admin-mobile-shop-meta">
                                <div><dt>दुकान मालिक</dt><dd>{{ $shop->owner_name ?: ($owner?->name ?? '—') }}</dd></div>
                                <div><dt>ईमेल / मोबाइल</dt><dd>{{ $shop->email ?: ($owner?->email ?? '—') }}<span>{{ $shop->mobile ?: ($owner?->mobile ?? '—') }}</span></dd></div>
                                <div><dt>यूज़र</dt><dd>{{ number_format($shop->users_count) }}</dd></div>
                                <div><dt>ईमेल सत्यापन</dt><dd>{{ $owner?->email_verified_at ? 'सत्यापित' : 'बाकी' }}</dd></div>
                                <div><dt>रजिस्ट्रेशन</dt><dd>{{ $shop->created_at?->format('d-m-Y') ?? '—' }}</dd></div>
                            </dl>
                            <a class="admin-mobile-shop-action" href="{{ route('admin.shops.show', $shop) }}">दुकान का विवरण देखें <i class="ti ti-arrow-left"></i></a>
                        </article>
                    @empty
                        <div class="admin-empty">कोई दुकान नहीं मिली।</div>
                    @endforelse
                </div>
                <div class="admin-pagination">{{ $shops->links() }}</div>
            </section>
        </main>
    </div>
</div>
@endsection