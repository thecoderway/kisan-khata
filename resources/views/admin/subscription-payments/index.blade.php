@extends('admin.layout')
@section('title', 'UPI भुगतान')
@section('page-title', 'UPI भुगतान')
@section('body')
<div class="admin-shell-layout">
    @include('admin.partials.sidebar')
    <div class="admin-main">
        @include('admin.partials.topbar')
        <main class="admin-content">
            <div class="admin-page-heading"><div><span class="admin-eyebrow">MANUAL PAYMENT VERIFICATION</span><h1>UPI भुगतान</h1><p>दुकानदारों द्वारा जमा किए गए भुगतान सत्यापित करें।</p></div></div>
            @if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <section class="admin-stat-grid"><div class="admin-stat-card"><span>जाँच लंबित</span><strong>{{ number_format($pendingCount) }}</strong></div><div class="admin-stat-card"><span>दिखाए गए रिकॉर्ड</span><strong>{{ number_format($payments->total()) }}</strong></div></section>
            <section class="admin-card">
                <form class="admin-toolbar" method="GET" action="{{ route('admin.subscription-payments.index') }}">
                    <label class="admin-filter-search"><span>UTR या दुकान खोजें</span><input class="form-control" type="search" name="search" value="{{ $search }}" maxlength="100"></label>
                    <label class="admin-filter-status"><span>स्थिति</span><select class="form-select" name="status"><option value="">सभी</option><option value="pending" @selected($status === 'pending')>जाँच लंबित</option><option value="approved" @selected($status === 'approved')>स्वीकृत</option><option value="rejected" @selected($status === 'rejected')>अस्वीकृत</option></select></label>
                    <button class="btn admin-button admin-button-secondary" type="submit">खोजें</button>
                    @if ($search !== '' || $status !== '')<a class="admin-link" href="{{ route('admin.subscription-payments.index') }}">रीसेट</a>@endif
                </form>
                <div class="admin-table-wrap"><table class="table table-vcenter admin-table">
                    <thead><tr><th>दुकान</th><th>प्लान</th><th>राशि</th><th>UTR</th><th>जमा तारीख</th><th>स्थिति</th><th>कार्रवाई</th></tr></thead>
                    <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td><strong>{{ $payment->shop?->name ?? '—' }}</strong><div class="admin-subtle">दुकान #{{ $payment->shop_id }}</div></td>
                            <td>{{ $payment->plan?->name ?? '—' }}<div class="admin-subtle">{{ $payment->billing_interval === 'annual' ? 'वार्षिक' : 'मासिक' }}</div></td>
                            <td>₹{{ number_format((float) $payment->amount, 2) }}</td><td>{{ $payment->utr }}</td><td>{{ $payment->submitted_at?->format('d-m-Y H:i') ?? '—' }}</td>
                            <td><span class="admin-pill {{ $payment->status === 'approved' ? 'active' : '' }}">{{ $payment->status === 'approved' ? 'स्वीकृत' : ($payment->status === 'rejected' ? 'अस्वीकृत' : 'जाँच लंबित') }}</span></td>
                            <td><div class="d-flex flex-wrap gap-2">
                                <a class="btn admin-button admin-button-secondary btn-sm" href="{{ route('admin.subscription-payments.screenshot', $payment) }}">Screenshot</a>
                                @if ($payment->status === 'pending')
                                    <form method="POST" action="{{ route('admin.subscription-payments.approve', $payment) }}" data-kk-confirm="क्या आपने UPI ऐप / बैंक रिकॉर्ड में प्राप्त राशि और UTR का मिलान कर लिया है? स्वीकृति के बाद दुकान की सदस्यता सक्रिय या नवीनीकृत हो जाएगी।" data-kk-confirm-title="UPI भुगतान स्वीकृत करें?" data-kk-confirm-action="भुगतान स्वीकृत करें" data-kk-confirm-variant="danger">@csrf<button class="btn admin-button admin-button-primary btn-sm" type="submit">स्वीकृत करें</button></form>
                                    <details class="w-100"><summary class="admin-link">अस्वीकृत करें</summary><form class="mt-2" method="POST" action="{{ route('admin.subscription-payments.reject', $payment) }}">@csrf<label class="form-label" for="reject-reason-{{ $payment->id }}">अस्वीकृति का कारण</label><textarea class="form-control mb-2" id="reject-reason-{{ $payment->id }}" name="rejection_reason" rows="2" minlength="5" maxlength="1000" required></textarea><button class="btn admin-button admin-button-secondary btn-sm" type="submit">अस्वीकृत करें</button></form></details>
                                @else
                                    <span class="admin-subtle">{{ $payment->reviewer?->name ?? 'Admin' }} · {{ $payment->reviewed_at?->format('d-m-Y H:i') }}</span>
                                    @if ($payment->rejection_reason)<div class="admin-subtle">{{ $payment->rejection_reason }}</div>@endif
                                @endif
                            </div></td>
                        </tr>
                    @empty<tr><td colspan="7" class="admin-empty">कोई भुगतान रिकॉर्ड नहीं मिला।</td></tr>@endforelse
                    </tbody>
                </table></div>
                <div class="admin-pagination">{{ $payments->links() }}</div>
            </section>
        </main>
    </div>
</div>
@endsection
