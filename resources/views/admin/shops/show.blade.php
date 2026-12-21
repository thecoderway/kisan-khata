@extends('admin.layout')
@section('title', $shop->name)
@section('body')
<header class="platform-header">
    <a class="platform-brand" href="{{ route('admin.shops.index') }}">Kisan Khata <span class="platform-muted">/ Platform Admin</span></a>
    <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="platform-button" type="submit">लॉगआउट</button></form>
</header>
<main class="platform-main">
    <p><a href="{{ route('admin.shops.index') }}">← दुकानों की सूची</a></p>
    <section class="platform-card">
        <p class="platform-muted">दुकान #{{ $shop->id }}</p>
        <h1 style="font-size:26px;margin:4px 0">{{ $shop->name }}</h1>
        <p><span class="platform-pill {{ $shop->status }}">{{ match ($shop->status) {'active' => 'सक्रिय', 'suspended' => 'निलंबित', 'closed' => 'बंद', default => $shop->status} }}</span></p>
        <div class="platform-grid">
            <div><div class="platform-stat-label">मालिक</div><strong>{{ $shop->owner_name }}</strong></div>
            <div><div class="platform-stat-label">ईमेल</div><strong>{{ $shop->email ?: '—' }}</strong></div>
            <div><div class="platform-stat-label">मोबाइल</div><strong>{{ $shop->mobile ?: '—' }}</strong></div>
            <div><div class="platform-stat-label">गाँव / जिला</div><strong>{{ collect([$shop->village, $shop->district, $shop->state])->filter()->implode(', ') ?: '—' }}</strong></div>
            <div><div class="platform-stat-label">पंजीकरण</div><strong>{{ $shop->created_at?->format('d-m-Y H:i') ?? '—' }}</strong></div>
            <div><div class="platform-stat-label">पता</div><strong>{{ $shop->address ?: '—' }}</strong></div>
        </div>
    </section>
    <section class="platform-card" style="margin-top:18px">
        <h2 style="font-size:20px">दुकान के यूज़र</h2>
        <div class="platform-table-wrap"><table class="platform-table">
            <thead><tr><th>नाम</th><th>भूमिका</th><th>ईमेल</th><th>मोबाइल</th><th>ईमेल सत्यापन</th><th>खाता</th></tr></thead>
            <tbody>
            @forelse ($shop->users as $user)
                <tr>
                    <td>{{ $user->name }}</td><td>{{ match ($user->role) {'owner' => 'मालिक', 'manager' => 'प्रबंधक', 'staff' => 'कर्मचारी', default => $user->role} }}</td>
                    <td>{{ $user->email ?: '—' }}</td><td>{{ $user->mobile ?: '—' }}</td>
                    <td>{{ $user->email_verified_at ? 'सत्यापित' : 'बाकी' }}</td>
                    <td>{{ $user->is_active ? 'सक्रिय' : 'निष्क्रिय' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center">कोई यूज़र नहीं मिला।</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</main>
@endsection
