@extends('layouts.app')

@section('title', 'सक्रिय डिवाइस')
@section('page-title', 'सक्रिय डिवाइस')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">खाते की सुरक्षा</span>
            <h1>सक्रिय डिवाइस</h1>
            <p>आपका खाता जिन डिवाइसों पर खुला है, उन्हें यहाँ देख और लॉगआउट कर सकते हैं।</p>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    @error('session')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror

    <section class="content-card">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
            <div>
                <h2 class="h3 mb-1">आपके लॉगिन</h2>
                <p class="text-secondary mb-0">वर्तमान डिवाइस को अलग से दिखाया गया है।</p>
            </div>
            @if ($sessions->total() > 1)
                <form method="POST" action="{{ route('devices.revoke-others') }}" data-kk-confirm="क्या आप बाकी सभी डिवाइस से लॉगआउट करना चाहते हैं?" data-kk-confirm-title="बाकी डिवाइस लॉगआउट करें" data-kk-confirm-action="हाँ, लॉगआउट करें" data-kk-confirm-variant="danger">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="ti ti-device-desktop-off me-1" aria-hidden="true"></i>
                        बाकी सभी डिवाइस से लॉगआउट करें
                    </button>
                </form>
            @endif
        </div>

        @forelse ($sessions as $device)
            <article class="card mb-3">
                <div class="card-body">
                    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                        <div class="d-flex align-items-start gap-3">
                            <span class="avatar avatar-lg bg-primary-lt text-primary">
                                <i class="ti {{ $device->device_type === 'मोबाइल' ? 'ti-device-mobile' : 'ti-device-laptop' }} fs-2" aria-hidden="true"></i>
                            </span>
                            <div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h3 class="h4 mb-0">{{ $device->browser }}</h3>
                                    @if ($device->is_current)
                                        <span class="badge bg-success-lt text-success">यह डिवाइस</span>
                                    @endif
                                </div>
                                <p class="text-secondary mb-2">{{ $device->platform }} · {{ $device->device_type }}</p>
                                <dl class="row g-2 mb-0">
                                    <div class="col-auto">
                                        <dt class="text-secondary small">IP पता</dt>
                                        <dd class="mb-0">{{ $device->ip_address ?: 'उपलब्ध नहीं' }}</dd>
                                    </div>
                                    <div class="col-auto">
                                        <dt class="text-secondary small">आखिरी गतिविधि</dt>
                                        <dd class="mb-0">{{ \Illuminate\Support\Carbon::createFromTimestamp((int) $device->last_activity)->format('d M Y, h:i A') }}</dd>
                                    </div>
                                </dl>
                            </div>
                        </div>

                        @unless ($device->is_current)
                            <form method="POST" action="{{ route('devices.revoke') }}">
                                @csrf
                                <input type="hidden" name="session" value="{{ $device->selector }}">
                                <button type="submit" class="btn btn-outline-danger">
                                    <i class="ti ti-logout me-1" aria-hidden="true"></i>
                                    इस डिवाइस को लॉगआउट करें
                                </button>
                            </form>
                        @endunless
                    </div>
                </div>
            </article>
        @empty
            <div class="empty">
                <div class="empty-icon"><i class="ti ti-device-laptop"></i></div>
                <p class="empty-title">कोई सक्रिय डिवाइस नहीं मिला</p>
                <p class="empty-subtitle text-secondary">अगली बार लॉगिन करने पर डिवाइस यहाँ दिखाई देगा।</p>
            </div>
        @endforelse

        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mt-4">
            <p class="text-secondary mb-0" aria-live="polite">
                कुल {{ number_format($sessions->total()) }} में से
                {{ $sessions->total() ? $sessions->firstItem().'–'.$sessions->lastItem() : '0–0' }} डिवाइस
            </p>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <form method="GET" action="{{ route('devices.index') }}" class="d-flex align-items-center gap-2">
                    <label for="device-page-size" class="form-label mb-0">एक पेज पर</label>
                    <select id="device-page-size" name="pageSize" class="form-select form-select-sm">
                        @foreach ([10, 20, 50, 100] as $size)
                            <option value="{{ $size }}" @selected($sessions->perPage() === $size)>{{ $size }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-outline-secondary btn-sm">लागू करें</button>
                    <span class="text-secondary">डिवाइस</span>
                </form>
                {{ $sessions->links('pagination::bootstrap-5') }}
            </div>
        </div>
    </section>
@endsection
