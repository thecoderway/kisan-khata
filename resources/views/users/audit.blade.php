@extends('layouts.app')

@section('title', 'स्टाफ गतिविधि इतिहास')
@section('page-title', 'स्टाफ गतिविधि इतिहास')

@section('content')
    <div class="page-heading staff-audit-page-heading">
        <div>
            <span class="eyebrow">स्टाफ की गतिविधियों का रिकॉर्ड</span>
            <h1>स्टाफ गतिविधि इतिहास</h1>
            <p>दुकान के स्टाफ और प्रबंधक के खाते में हुए बदलाव यहाँ देखें।</p>
        </div>
        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">
            <i class="ti ti-arrow-left me-1"></i> स्टाफ प्रबंधन
        </a>
    </div>

    <section class="content-card staff-audit-workspace" data-user-audit-history>
        <details class="staff-audit-disclosure staff-audit-report">
            <summary>
                <span>
                    <i class="ti ti-chart-bar me-2" aria-hidden="true"></i>
                    <span><strong>रिपोर्ट देखें</strong><small>कुल गतिविधियों की जानकारी</small></span>
                </span>
                <span class="staff-audit-summary-value">{{ number_format($logs->total()) }} रिकॉर्ड</span>
                <i class="ti ti-chevron-down staff-audit-chevron" aria-hidden="true"></i>
            </summary>
            <div class="staff-audit-report-content">
                <div class="staff-audit-stat">
                    <span>कुल गतिविधियाँ</span>
                    <strong>{{ number_format($logs->total()) }}</strong>
                </div>
                <p>यहाँ दुकान के स्टाफ और प्रबंधक के खाते में हुए बदलावों का सुरक्षित रिकॉर्ड दिखता है। पुराने रिकॉर्ड बदले या मिटाए नहीं जाते।</p>
            </div>
        </details>

        <details class="staff-audit-disclosure staff-audit-filters" data-audit-filter-disclosure>
            <summary>
                <span>
                    <i class="ti ti-filter me-2" aria-hidden="true"></i>
                    <span><strong>खोज और फ़िल्टर</strong><small>नाम, कारण या गतिविधि के अनुसार खोजें</small></span>
                </span>
                <i class="ti ti-chevron-down staff-audit-chevron" aria-hidden="true"></i>
            </summary>
            <form method="GET" action="{{ route('users.audit') }}" class="staff-audit-filter-form" role="search" data-audit-filters>
                <div class="staff-audit-filter-fields">
                    <div>
                        <label for="audit-search" class="form-label">नाम या कारण से खोजें</label>
                        <input id="audit-search" type="search" name="q" value="{{ request('q') }}" class="form-control" maxlength="100" placeholder="नाम या कारण लिखें" autocomplete="off">
                    </div>
                    <div>
                        <label for="audit-action" class="form-label">किस तरह की गतिविधि</label>
                        <select id="audit-action" name="action" class="form-select">
                            <option value="all" @selected(request('action', 'all') === 'all')>सभी गतिविधियाँ</option>
                            <option value="user.created" @selected(request('action') === 'user.created')>नया स्टाफ जोड़ा</option>
                            <option value="user.deactivated" @selected(request('action') === 'user.deactivated')>स्टाफ निष्क्रिय किया</option>
                            <option value="user.reactivated" @selected(request('action') === 'user.reactivated')>स्टाफ फिर सक्रिय किया</option>
                            <option value="user.role_changed" @selected(request('action') === 'user.role_changed')>भूमिका बदली</option>
                        </select>
                    </div>
                    <input type="hidden" name="pageSize" value="{{ $logs->perPage() }}">
                    <button type="button" class="btn btn-outline-secondary staff-audit-reset" data-audit-filter-reset @if (!request('q') && request('action', 'all') === 'all') hidden @endif>
                        फ़िल्टर हटाएँ
                    </button>
                </div>
            </form>
        </details>

        <div class="staff-audit-results-heading">
            <div><h2>गतिविधियों की सूची</h2><p>सबसे नई गतिविधि सबसे ऊपर दिखाई देती है।</p></div>
        </div>
        <div class="visually-hidden" data-audit-filter-status role="status" aria-live="polite"></div>
        <div id="audit-results" data-audit-results aria-live="polite">
            @include('users.partials.audit-results', ['logs' => $logs])
        </div>
    </section>
@endsection
