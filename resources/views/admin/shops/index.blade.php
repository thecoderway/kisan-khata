@extends('admin.layout')
@section('title', 'Shops')
@section('body')
<header class="platform-header">
    <a class="platform-brand" href="{{ route('admin.shops.index') }}">Kisan Khata <span class="platform-muted">/ Platform Admin</span></a>
    <form method="POST" action="{{ route('admin.logout') }}">
        @csrf
        <button class="platform-button" type="submit">लॉगआउट</button>
    </form>
</header>
<main class="platform-main">
    <div style="display:flex;align-items:end;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div><p class="platform-muted" style="margin:0">Platform Overview</p><h1 style="font-size:26px;margin:4px 0">दुकानों की सूची</h1></div>
        <span class="platform-muted">कुल {{ number_format($totalShops) }} दुकानें</span>
    </div>
    <section class="platform-grid" aria-label="Shop summary">
        <div class="platform-card"><div class="platform-stat-label">कुल दुकानें</div><div class="platform-stat-value">{{ number_format($totalShops) }}</div></div>
        <div class="platform-card"><div class="platform-stat-label">सक्रिय दुकानें</div><div class="platform-stat-value">{{ number_format($activeShops) }}</div></div>
        <div class="platform-card"><div class="platform-stat-label">निलंबित दुकानें</div><div class="platform-stat-value">{{ number_format($suspendedShops) }}</div></div>
    </section>
    <section class="platform-card">
        <form class="platform-toolbar" method="GET" action="{{ route('admin.shops.index') }}">
            <input type="search" name="search" value="{{ $search }}" placeholder="दुकान, मालिक, ईमेल या मोबाइल खोजें" aria-label="दुकान खोजें">
            <select name="status" aria-label="दुकान की स्थिति">
                <option value="">सभी स्थितियाँ</option>
                <option value="active" @selected($status === 'active')>सक्रिय</option>
                <option value="suspended" @selected($status === 'suspended')>निलंबित</option>
                <option value="closed" @selected($status === 'closed')>बंद</option>
            </select>
            <button class="platform-button" type="submit">खोजें</button>
            @if ($search !== '' || $status !== '')
                <a href="{{ route('admin.shops.index') }}" style="align-self:center">रीसेट</a>
            @endif
        </form>
        <div class="platform-table-wrap">
            <table class="platform-table">
                <thead><tr><th>दुकान</th><th>दुकान मालिक</th><th>ईमेल / मोबाइल</th><th>यूज़र</th><th>ईमेल सत्यापन</th><th>स्थिति</th><th>रजिस्ट्रेशन</th></tr></thead>
                <tbody>
                @forelse ($shops as $shop)
                    @php($owner = $shop->users->first())
                    <tr>
                        <td><a href="{{ route('admin.shops.show', $shop) }}"><strong>{{ $shop->name }}</strong></a><div class="platform-muted">#{{ $shop->id }}</div></td>
                        <td>{{ $shop->owner_name ?: ($owner?->name ?? '—') }}</td>
                        <td>{{ $shop->email ?: ($owner?->email ?? '—') }}<div class="platform-muted">{{ $shop->mobile ?: ($owner?->mobile ?? '—') }}</div></td>
                        <td>{{ number_format($shop->users_count) }}</td>
                        <td>{{ $owner?->email_verified_at ? 'सत्यापित' : 'बाकी' }}</td>
                        <td><span class="platform-pill {{ $shop->status }}">{{ match ($shop->status) {'active' => 'सक्रिय', 'suspended' => 'निलंबित', 'closed' => 'बंद', default => $shop->status} }}</span></td>
                        <td>{{ $shop->created_at?->format('d-m-Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;padding:32px">कोई दुकान नहीं मिली।</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="platform-pagination">{{ $shops->links() }}</div>
    </section>
</main>
@endsection
