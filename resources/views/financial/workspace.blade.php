@extends('layouts.app')

@section('title', $section === 'sales' ? 'बिक्री' : ($section === 'payments' ? 'जमा' : ($section === 'cash-movements' ? 'नकद आवक-जावक' : ($section === 'ledger' ? 'ग्राहक खाता' : ($section === 'interest' ? 'लेट फीस की सेटिंग' : ($section === 'interest-history' ? 'लेट फीस इतिहास' : ($section === 'reconciliation' ? 'मिलान' : 'वित्तीय ऑडिट')))))))
@section('page-title', $section === 'sales' ? 'बिक्री' : ($section === 'payments' ? 'जमा' : ($section === 'cash-movements' ? 'नकद आवक-जावक' : ($section === 'ledger' ? 'ग्राहक खाता' : ($section === 'interest' ? 'लेट फीस की सेटिंग' : ($section === 'interest-history' ? 'लेट फीस इतिहास' : ($section === 'reconciliation' ? 'लेखा मिलान' : 'वित्तीय ऑडिट')))))))

@section('content')
@php
    $labels = [
        'sales' => ['बिक्री रजिस्टर', 'दुकान की सभी पोस्ट की गई बिक्री देखें और नई बिक्री दर्ज करें।'],
        'payments' => ['जमा रजिस्टर', 'ग्राहकों से प्राप्त भुगतान और उनकी स्थिति देखें।'],
        'cash-movements' => ['नकद आवक-जावक रजिस्टर', 'नकद प्राप्ति, भुगतान रिवर्सल और ग्राहक वापसी की नकद निकासी देखें।'],
        'ledger' => ['ग्राहक खाता-बही', 'ग्राहक चुनकर मूलधन और लेट फीस (लेट फीस) का चलता शेष देखें।'],
        'interest' => ['लेट फीस की सेटिंग', 'दुकान की प्रभावी तिथि से लागू लेट फीस नीति और ग्राहक विशेष दरें नियंत्रित करें।'],
        'interest-history' => ['लेट फीस इतिहास', 'ग्राहक चुनकर पहले लगी लेट फीस का हिसाब देखें।'],
        'reconciliation' => ['लेखा मिलान', 'खाता-बही और खाते का शेष में अंतर जाँचें; सुधार केवल दुकान मालिक कर सकता है।'],
        'audit' => ['वित्तीय ऑडिट', 'वित्तीय नीतियों, सुधारों और खाते के शेष में बदलाव का अपरिवर्तनीय इतिहास।'],
    ];
@endphp
<div class="page-heading">
    <div>
        <span class="eyebrow">किसान खाता · वित्तीय प्रबंधन</span>
        <h1>{{ $labels[$section][0] }}</h1>
        <p>{{ $labels[$section][1] }}</p>
    </div>
    @if (in_array($section, ['sales', 'payments'], true))
        <div class="d-flex flex-wrap align-items-center gap-2 financial-register-actions">
            <button class="btn btn-sm btn-outline-success" type="button" id="financial-export" title="CSV डाउनलोड करें" aria-label="CSV डाउनलोड करें"><i class="ti ti-file-spreadsheet me-1" aria-hidden="true"></i><span>CSV</span></button>
            <button class="btn btn-sm btn-outline-secondary" type="button" id="financial-print" title="प्रिंट या PDF बनाएँ" aria-label="प्रिंट या PDF बनाएँ"><i class="ti ti-printer me-1" aria-hidden="true"></i><span>PDF</span></button>
            <button class="btn btn-primary kk-primary" type="button" id="financial-create"><i class="ti ti-plus me-1"></i> नया {{ $section === 'sales' ? 'बिक्री रिकॉर्ड' : 'भुगतान' }}</button>
        </div>
    @endif
    @if ($section === 'ledger')
        <button class="btn btn-outline-primary" type="button" id="financial-ledger-print"><i class="ti ti-printer me-1" aria-hidden="true"></i> प्रिंट / PDF</button>
    @endif
</div>

<div class="content-card mb-3">
    @if ($section === 'interest')
        <div class="content-card-header interest-policy-header">
            <div class="interest-policy-heading-copy">
                <h2>लेट फीस नीति</h2>
                <p>पहले दुकान की सामान्य नीति तय करें। जरूरत होने पर किसी एक ग्राहक के लिए अलग दर रख सकते हैं।</p>
            </div>
            <div class="interest-policy-actions">
                <button type="button" class="btn btn-outline-success" id="open-shop-policy-drawer"><i class="ti ti-settings me-1" aria-hidden="true"></i> दुकान की नीति बदलें</button>
                <button type="button" class="btn btn-primary kk-primary" id="open-customer-policy-drawer"><i class="ti ti-user-cog me-1" aria-hidden="true"></i> ग्राहक की विशेष दर</button>
            </div>
        </div>
    @endif
    @if ($section === 'interest-history')
        <details class="financial-history-filters" open>
            <summary><span><i class="ti ti-adjustments-horizontal me-1" aria-hidden="true"></i> ग्राहक और तारीख चुनें</span><i class="ti ti-chevron-down financial-history-filter-chevron" aria-hidden="true"></i></summary>
            <div class="financial-toolbar">
                <div class="financial-filter-grid">
                    <div>
                        <label class="form-label" for="interest-history-customer-search">ग्राहक का नाम</label>
                        <input class="form-control" type="search" id="interest-history-customer-search" data-customer-filter-search data-customer-select="interest-history-customer" placeholder="ग्राहक का नाम लिखें…" autocomplete="off">
                        <select class="visually-hidden" id="interest-history-customer" data-customer-filter-select aria-hidden="true" tabindex="-1"><option value="">ग्राहक चुनें</option></select>
                    </div>
                    <div>
                        <label class="form-label" for="financial-period">कितने समय का हिसाब?</label>
                        <select class="form-select" id="financial-period">
                            <option value="today">आज</option><option value="this_month">इस माह</option><option value="last_3_months">पिछले 3 माह</option><option value="last_6_months" selected>पिछले 6 माह</option><option value="this_year">इस साल</option><option value="last_2_years">पिछले 2 साल</option><option value="custom">अपनी तारीख चुनें</option>
                        </select>
                    </div>
                    <div data-financial-custom-date hidden><label class="form-label" for="financial-from">किस तारीख से</label><input class="form-control" type="date" id="financial-from"></div>
                    <div data-financial-custom-date hidden><label class="form-label" for="financial-to">किस तारीख तक</label><input class="form-control" type="date" id="financial-to"></div>
                </div>
            </div>
        </details>
    @endif   @if (in_array($section, ['sales', 'payments', 'cash-movements'], true))
        <details id="financial-filter-details" class="financial-filter-details" open>
            <summary>
                <span><i class="ti ti-adjustments-horizontal me-1" aria-hidden="true"></i> फ़िल्टर</span>
                <i class="ti ti-chevron-down financial-filter-chevron" aria-hidden="true"></i>
            </summary>
            <form id="financial-filters" class="financial-toolbar" role="search">
            <div class="financial-filter-grid">
                <div class="financial-search-field">
                    <label class="form-label" for="financial-search">खोजें</label>
                    <div class="input-icon">
                        <span class="input-icon-addon"><i class="ti ti-search" aria-hidden="true"></i></span>
                        <input class="form-control" type="search" id="financial-search" name="q" maxlength="100" placeholder="नंबर, ग्राहक या मोबाइल…" autocomplete="off">
                    </div>
                </div>
                <div>
                    @include('financial.partials.village-filter', [
                        'inputId' => 'financial-village-search',
                        'selectId' => 'financial-village',
                        'selectName' => 'village_code',
                        'villages' => $villages,
                    ])
                </div>
                <div>
                    <label class="form-label" for="financial-period">तारीख की अवधि</label>
                    <select class="form-select" id="financial-period" name="period">
                        <option value="today">आज</option>
                        <option value="this_month">इस माह</option>
                        <option value="last_3_months">पिछले 3 माह</option>
                        <option value="last_6_months" selected>पिछले 6 माह</option>
                        <option value="this_year">इस साल</option>
                        <option value="last_2_years">पिछले 2 साल</option>
                        <option value="custom">कस्टम तारीख</option>
                    </select>
                </div>
                <div data-financial-custom-date hidden>
                    <label class="form-label" for="financial-from">तारीख से</label>
                    <input class="form-control" type="date" id="financial-from" name="from">
                </div>
                <div data-financial-custom-date hidden>
                    <label class="form-label" for="financial-to">तारीख तक</label>
                    <input class="form-control" type="date" id="financial-to" name="to">
                </div>
                @if ($section === 'sales')
                    <div><label class="form-label" for="financial-status">भुगतान स्थिति</label><select class="form-select" id="financial-status" name="payment_status"><option value="">सभी स्थितियाँ</option><option value="UNPAID">उधार</option><option value="PARTIALLY_PAID">आंशिक जमा</option><option value="PAID">जमा पूर्ण</option></select></div>
                @elseif ($section === 'payments')
                    <div><label class="form-label" for="financial-method">भुगतान माध्यम</label><select class="form-select" id="financial-method" name="payment_method"><option value="">सभी माध्यम</option><option value="CASH">नकद</option><option value="UPI">यूपीआई</option><option value="BANK">बैंक</option><option value="CHEQUE">चेक</option></select></div>
                @endif
                <div><label class="form-label" for="financial-sort">क्रम</label><select class="form-select" id="financial-sort" name="sort"><option value="date_desc">नई तारीख पहले</option><option value="date_asc">पुरानी तारीख पहले</option><option value="amount_desc">बड़ी राशि पहले</option><option value="amount_asc">छोटी राशि पहले</option></select></div>
                <div class="financial-filter-action"><button class="btn btn-outline-secondary" type="button" data-financial-reset><i class="ti ti-x me-1"></i> साफ़ करें</button></div>
            </div>
            </form>
        </details>
    @else
        @if ($section === 'ledger')
            <details id="financial-ledger-filter-details" class="financial-ledger-filter-details" open>
                <summary>
                    <span><i class="ti ti-adjustments-horizontal me-1" aria-hidden="true"></i> फ़िल्टर</span>
                    <small id="financial-ledger-filter-summary">ग्राहक नहीं चुना · पिछले 6 माह</small>
                    <i class="ti ti-chevron-down financial-ledger-filter-chevron" aria-hidden="true"></i>
                </summary>
        @endif
        <div class="financial-toolbar">
            <div class="financial-filter-grid">
                @if (in_array($section, ['ledger', 'reconciliation'], true))
                    <div><label class="form-label" for="financial-customer-search">ग्राहक</label><input class="form-control" type="search" id="financial-customer-search" data-customer-filter-search data-customer-select="financial-customer" placeholder="ग्राहक खोजें या चुनें…" autocomplete="off"><select class="visually-hidden" id="financial-customer" data-customer-filter-select aria-hidden="true" tabindex="-1"><option value="">ग्राहक चुनें</option></select></div>
                @endif
                @if ($section === 'ledger')
                    <div>
                        <label class="form-label" for="financial-period">तारीख की अवधि</label>
                        <select class="form-select" id="financial-period">
                            <option value="today">आज</option>
                            <option value="this_month">इस माह</option>
                            <option value="last_3_months">पिछले 3 माह</option>
                            <option value="last_6_months" selected>पिछले 6 माह</option>
                            <option value="this_year">इस साल</option>
                            <option value="last_2_years">पिछले 2 साल</option>
                            <option value="custom">कस्टम तारीख</option>
                        </select>
                    </div>
                    <div data-financial-custom-date hidden>
                        <label class="form-label" for="financial-from">तारीख से</label>
                        <input class="form-control" type="date" id="financial-from">
                    </div>
                    <div data-financial-custom-date hidden>
                        <label class="form-label" for="financial-to">तारीख तक</label>
                        <input class="form-control" type="date" id="financial-to">
                    </div>
                @elseif ($section === 'audit')
                    <div><label class="form-label" for="financial-from">तारीख से</label><input class="form-control" type="date" id="financial-from"></div>
                    <div><label class="form-label" for="financial-to">तारीख तक</label><input class="form-control" type="date" id="financial-to"></div>
                @endif
                @if ($section === 'audit')
                    <div><label class="form-label" for="financial-action">किस तरह का बदलाव?</label><select class="form-select" id="financial-action"><option value="">सभी बदलाव</option><option value="financial.shop_interest_policy_updated">दुकान की लेट फीस नीति बदली</option><option value="financial.customer_interest_policy_updated">ग्राहक की विशेष दर बदली</option><option value="financial.customer_projection_repaired">खाते के शेष में सुधार</option></select></div>
                @endif
                @if (! in_array($section, ['interest-history', 'ledger', 'reconciliation', 'audit'], true))
                <div class="financial-filter-action"><button class="btn btn-outline-secondary" id="financial-refresh" type="button"><i class="ti ti-refresh me-1"></i> रिफ्रेश</button></div>
                @endif
            </div>
        </div>
        @if ($section === 'ledger')
            </details>
        @endif
    @endif
    @if (in_array($section, ['sales', 'payments', 'cash-movements'], true))
        <div class="financial-summary-toggle px-3 pt-3">
            <button type="button" id="financial-summary-toggle" class="btn btn-link p-0" aria-controls="financial-summary" aria-expanded="false">
                <i class="ti ti-chart-bar me-1" aria-hidden="true"></i>
                <span>{{ $section === 'payments' ? 'जमा रिपोर्ट देखें' : 'रिपोर्ट देखें' }}</span>
            </button>
        </div>
        <div id="financial-summary" class="p-3 border-bottom" aria-live="polite" hidden>
            <div class="text-secondary small">सारांश लोड हो रहा है…</div>
        </div>
    @endif
    <div id="financial-feedback" class="px-3 pt-3" aria-live="polite"></div>
    <div id="financial-results" aria-live="polite" aria-busy="true">
        <div class="empty-state"><i class="ti ti-loader-2"></i><h3>डेटा लोड हो रहा है…</h3></div>
    </div>
</div>



@if ($section === 'reconciliation')
    <div class="content-card mt-3 financial-reconciliation-repair" id="projection-repair-card" hidden>
        <div class="content-card-header">
            <div>
                <h2>खाते के शेष में सुधार</h2>
                <p class="mb-0">यह विकल्प तभी इस्तेमाल करें जब ऊपर अंतर दिखाई दे और उसकी जाँच कर ली हो। सुधार से पहले और बाद का परिणाम लेखा-जाँच अभिलेख में दर्ज होगा।</p>
            </div>
        </div>
        <form id="projection-repair-form" class="financial-form-grid p-3">
            <div class="financial-reconciliation-repair__warning financial-form-wide" role="note">
                <strong>ध्यान दें</strong>
                <span>यह केवल खाते के शेष और उससे जुड़े projection को दोबारा बनाता है। बिक्री, जमा और मूल खाता-बही प्रविष्टियाँ नहीं बदलता।</span>
            </div>
            <div class="financial-form-wide">
                <label class="form-label" for="projection-repair-reason">सुधार का कारण (अनिवार्य)</label>
                <textarea class="form-control" id="projection-repair-reason" name="reason" minlength="10" maxlength="500" required rows="3" placeholder="कम से कम 10 अक्षरों में कारण लिखें"></textarea>
                <div class="form-hint">उदाहरण: मिलान में खाते का शेष अलग मिला।</div>
            </div>
            <div class="financial-form-submit">
                <button class="btn btn-outline-danger" type="submit">खाते के शेष में सुधार करें</button>
            </div>
            <div id="projection-repair-feedback" class="financial-form-wide" aria-live="polite"></div>
        </form>
    </div>
@endif
@endsection

@push('drawers')
    @if ($section === 'interest')
        <x-ui.action-drawer id="shop-interest-policy-drawer" title="दुकान की लेट फीस नीति">
            <form id="shop-policy-form" class="financial-form-grid interest-policy-form" method="POST" action="{{ url('/api/v1/interest-policy') }}" data-drawer-ajax>
                @csrf
                <div><label class="form-label" for="shop-policy-effective-from">लागू होने की तारीख</label><input class="form-control" id="shop-policy-effective-from" type="date" name="effective_from" min="{{ now()->toDateString() }}" required></div>
                <div><label class="form-label" for="shop-policy-rate">मासिक लेट फीस दर (%)</label><input class="form-control" id="shop-policy-rate" type="number" name="monthly_rate_percent" min="0" max="100" step="0.00000001" inputmode="decimal" required><small class="form-hint">उदाहरण: 2 का मतलब हर महीने 2%।</small></div>
                <div><label class="form-label" for="shop-policy-grace">बिना लेट फीस के दिन</label><input class="form-control" id="shop-policy-grace" type="number" name="grace_days" min="0" max="365" value="30" inputmode="numeric" required><small class="form-hint">इस अवधि में लेट फीस नहीं लगेगी।</small></div>
                <div><label class="form-label" for="shop-policy-waterfall">जमा राशि पहले कहाँ घटेगी?</label><select class="form-select" id="shop-policy-waterfall" name="payment_waterfall"><option value="PRINCIPAL_FIRST">पहले मूलधन</option><option value="INTEREST_FIRST">लेट फीस पहले</option></select></div>
                <div><label class="form-label" for="shop-policy-capitalization">लेट फीस को मूलधन में जोड़ना</label><select class="form-select" id="shop-policy-capitalization" name="capitalization_enabled"><option value="0">बंद</option><option value="1">चालू</option></select></div>
                <div><label class="form-label">वार्षिक हिसाब की तारीख 1 (महीना / दिन)</label><div class="d-flex gap-2"><input class="form-control" type="number" name="annual_settlement_month_1" min="1" max="12" value="3" aria-label="वार्षिक हिसाब का महीना 1" required><input class="form-control" type="number" name="annual_settlement_day_1" min="1" max="31" value="30" aria-label="वार्षिक हिसाब का दिन 1" required></div></div>
                <div><label class="form-label">वार्षिक हिसाब की तारीख 2 (महीना / दिन)</label><div class="d-flex gap-2"><input class="form-control" type="number" name="annual_settlement_month_2" min="1" max="12" value="10" aria-label="वार्षिक हिसाब का महीना 2" required><input class="form-control" type="number" name="annual_settlement_day_2" min="1" max="31" value="30" aria-label="वार्षिक हिसाब का दिन 2" required></div></div>
                <div class="interest-policy-form-section financial-form-wide"><strong>हिसाब की तारीखें और बदलाव का कारण</strong></div>
                <div class="financial-form-wide"><label class="form-label" for="shop-policy-reason">बदलाव का कारण</label><input class="form-control" id="shop-policy-reason" name="reason" minlength="10" maxlength="500" required></div>
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-outline-secondary" data-drawer-close>रद्द करें</button>
                <button type="submit" form="shop-policy-form" class="btn btn-primary kk-primary">नीति सेव करें <i class="ti ti-check ms-1" aria-hidden="true"></i></button>
            </x-slot:footer>
        </x-ui.action-drawer>
        <x-ui.action-drawer id="customer-interest-override-drawer" title="ग्राहक की विशेष लेट फीस दर">
            <form id="customer-policy-form" class="financial-form-grid interest-policy-form" method="POST" data-drawer-ajax>
                @csrf
                <div class="financial-form-wide"><label class="form-label" for="interest-customer">ग्राहक</label><select class="form-select" name="customer_id" required id="interest-customer" data-customer-searchable><option value="">ग्राहक चुनें</option></select></div>
                <div><label class="form-label" for="customer-policy-effective-from">लागू होने की तारीख</label><input class="form-control" id="customer-policy-effective-from" type="date" name="effective_from" min="{{ now()->addDay()->toDateString() }}" required></div>
                <div><label class="form-label" for="customer-policy-rate">इस ग्राहक की मासिक दर (%)</label><input class="form-control" id="customer-policy-rate" type="number" name="monthly_rate_percent" min="0" max="100" step="0.00000001" placeholder="दुकान की लेट फीस नीति से स्वतः लागू"></div>
                <div class="financial-form-wide"><label class="form-label" for="customer-policy-capitalization">लेट फीस मूलधन में जोड़ें?</label><select class="form-select" id="customer-policy-capitalization" name="capitalization_enabled"><option value="">दुकान की नीति से स्वतः लागू</option><option value="0">बंद</option><option value="1">चालू</option></select></div>
                <div class="financial-form-wide"><label class="form-label" for="customer-policy-reason">बदलाव का कारण</label><input class="form-control" id="customer-policy-reason" name="reason" minlength="10" maxlength="500" required></div>
            </form>
            <div id="customer-policy-history" class="interest-policy-history financial-form-wide" aria-live="polite"></div>
            <x-slot:footer>
                <button type="button" class="btn btn-outline-secondary" data-drawer-close>रद्द करें</button>
                <button type="submit" form="customer-policy-form" class="btn btn-primary kk-primary">विशेष दर सेव करें <i class="ti ti-check ms-1" aria-hidden="true"></i></button>
            </x-slot:footer>
        </x-ui.action-drawer>
    @endif
    @if ($section === 'interest-history')
        <x-ui.action-drawer id="interest-history-detail-drawer" title="लेट फीस का पूरा हिसाब" width="wide">
            <div id="interest-run-detail" class="financial-history-drawer-content" aria-live="polite"></div>
        </x-ui.action-drawer>
    @endif
    @if (in_array($section, ['sales', 'payments', 'ledger'], true))
        <x-ui.action-drawer id="financial-action-drawer" title="वित्तीय कार्रवाई" width="wide">
            <x-slot:footer>
                <button type="button" class="btn btn-outline-secondary" data-drawer-close>रद्द करें</button>
                <button type="submit" form="financial-drawer-form" class="btn btn-primary kk-primary" data-financial-drawer-submit>सेव करें <i class="ti ti-check ms-1" aria-hidden="true"></i></button>
            </x-slot:footer>
        </x-ui.action-drawer>
    @endif
@endpush

@push('scripts')
<script>
window.KKFinancialWorkspace = {
    section: @json($section),
    role: @json(auth()->user()->role),
    api: @json(url('/api/v1')),
    csrf: @json(csrf_token()),
    shopName: @json(app(\App\Tenancy\CurrentShop::class)->require()->name),
    today: @json(now(app(\App\Tenancy\CurrentShop::class)->require()->timezone)->toDateString()),
};
</script>

@endpush
