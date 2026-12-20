@php
    $activityLabels = [
        'user.created' => 'नया स्टाफ जोड़ा',
        'user.deactivated' => 'स्टाफ निष्क्रिय किया',
        'user.reactivated' => 'स्टाफ फिर सक्रिय किया',
        'user.role_changed' => 'भूमिका बदली',
    ];
    $roleLabels = ['manager' => 'प्रबंधक', 'staff' => 'कर्मचारी'];
@endphp

@if ($logs->isEmpty())
    <div class="staff-audit-empty">
        <i class="ti ti-history" aria-hidden="true"></i>
        <h3>कोई गतिविधि नहीं मिली</h3>
        <p>{{ request()->hasAny(['q', 'action']) ? 'खोज या फ़िल्टर बदलकर फिर देखें।' : 'स्टाफ से जुड़ी गतिविधियाँ होने पर उनका रिकॉर्ड यहाँ दिखाई देगा।' }}</p>
    </div>
@else
    <div class="staff-audit-cards" aria-label="स्टाफ गतिविधियों की सूची">
        @foreach ($logs as $log)
            <article class="staff-audit-card">
                <div class="staff-audit-card__top">
                    <div>
                        <span class="staff-audit-card__label">गतिविधि</span>
                        <h3>{{ $activityLabels[$log->action] ?? 'स्टाफ खाते में बदलाव' }}</h3>
                    </div>
                    <time datetime="{{ $log->created_at?->toIso8601String() }}" class="staff-audit-card__time">
                        {{ $log->created_at?->timezone(config('app.timezone'))->format('d M Y, h:i A') }}
                    </time>
                </div>
                <dl class="staff-audit-card__details">
                    <div><dt>किसने किया</dt><dd>{{ $log->actor?->name ?? 'उपलब्ध नहीं' }}</dd></div>
                    <div><dt>किसके खाते में</dt><dd>{{ $log->target?->name ?? 'उपलब्ध नहीं' }}</dd></div>
                    @if (isset($log->old_values['role']) || isset($log->new_values['role']))
                        <div><dt>पहले की भूमिका</dt><dd>{{ $roleLabels[$log->old_values['role'] ?? ''] ?? '—' }}</dd></div>
                        <div><dt>नई भूमिका</dt><dd>{{ $roleLabels[$log->new_values['role'] ?? ''] ?? '—' }}</dd></div>
                    @elseif (isset($log->old_values['is_active']) || isset($log->new_values['is_active']))
                        <div><dt>पहले की स्थिति</dt><dd>{{ ($log->old_values['is_active'] ?? false) ? 'सक्रिय' : 'निष्क्रिय' }}</dd></div>
                        <div><dt>नई स्थिति</dt><dd>{{ ($log->new_values['is_active'] ?? false) ? 'सक्रिय' : 'निष्क्रिय' }}</dd></div>
                    @endif
                </dl>
                <div class="staff-audit-card__reason">
                    <span>कारण</span>
                    <p>{{ $log->reason ?: 'कारण दर्ज नहीं किया गया' }}</p>
                </div>
            </article>
        @endforeach
    </div>
@endif

<div class="staff-audit-pagination">
    <div class="staff-audit-pagination-summary" aria-live="polite">
        @if ($logs->total() > 0)
            कुल {{ number_format($logs->total()) }} में से <strong>{{ $logs->firstItem() }}–{{ $logs->lastItem() }}</strong> रिकॉर्ड
        @else
            कुल 0 में से <strong>0–0</strong> रिकॉर्ड
        @endif
    </div>
    <div class="staff-audit-pagination-controls">
        <label class="staff-audit-page-size">
            <span>एक पेज पर</span>
            <select class="form-select form-select-sm" aria-label="एक पेज पर कितने रिकॉर्ड दिखाएँ" data-audit-page-size>
                @foreach ([10, 20, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($logs->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
            <span>रिकॉर्ड</span>
        </label>
        {{ $logs->onEachSide(1)->links('pagination::bootstrap-5') }}
    </div>
</div>
