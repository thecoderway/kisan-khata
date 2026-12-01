@extends('layouts.app')

@section('title', 'वित्तीय रिपोर्ट')
@section('page-title', 'वित्तीय रिपोर्ट')

@section('content')
<div class="page-heading">
    <div>
        <span class="eyebrow">किसान खाता · वित्तीय रिपोर्ट</span>
        <h1>वित्तीय रिपोर्ट सेंटर</h1>
        <p>दुकान की बिक्री, जमा, ग्राहक बकाया और लेट फीस का केवल देखने योग्य सारांश।</p>
    </div>
</div>

<div class="content-card">
    <div class="p-3 border-bottom">
        <div class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label" for="report-type">रिपोर्ट</label>
                <select class="form-select" id="report-type">
                    <option value="outstanding">ग्राहक बकाया (इस तारीख तक)</option>
                    <option value="sales">बिक्री रजिस्टर</option>
                    <option value="payments">जमा रजिस्टर</option>
                    @if (auth()->user()->role === \App\Models\User::ROLE_OWNER)
                        <option value="interest">लेट फीस रिपोर्ट (केवल दुकान मालिक)</option>
                    @endif
                </select>
            </div>
            <div class="col-md-2" id="report-as-of-wrap">
                <label class="form-label" for="report-as-of">किस तारीख तक</label>
                <input class="form-control" type="date" id="report-as-of">
            </div>
            <div class="col-md-2 d-none" id="report-from-wrap">
                <label class="form-label" for="report-from">तारीख से</label>
                <input class="form-control" type="date" id="report-from">
            </div>
            <div class="col-md-2 d-none" id="report-to-wrap">
                <label class="form-label" for="report-to">तारीख तक</label>
                <input class="form-control" type="date" id="report-to">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="report-customer-search">ग्राहक चुनें</label>
                <input class="form-control" type="search" id="report-customer-search" data-customer-filter-search data-customer-select="report-customer" placeholder="ग्राहक खोजें या चुनें…" autocomplete="off" disabled>
                <select class="visually-hidden" id="report-customer" data-customer-filter-select aria-hidden="true" tabindex="-1" disabled>
                    <option value="">सभी ग्राहक</option>
                </select>
            </div>
            <div class="col-md-1">
                <button class="btn btn-primary w-100" id="report-load" type="button">देखें</button>
            </div>
        </div>
        <div class="row g-3 mt-1" id="report-extra-filters">
            <div class="col-md-3">
                @include('financial.partials.village-filter', [
                    'inputId' => 'report-village-search',
                    'selectId' => 'report-village',
                    'villages' => $villages,
                ])
            </div>

            <div class="col-md-3" id="report-search-wrap">
                <label class="form-label" for="report-search">रिकॉर्ड नंबर / संदर्भ</label>
                <input class="form-control" id="report-search" maxlength="100" placeholder="बिक्री या जमा नंबर">
            </div>
            <div class="col-md-3 d-none" id="report-status-wrap">
                <label class="form-label" for="report-status">बिक्री स्थिति</label>
                <select class="form-select" id="report-status">
                    <option value="">सभी स्थितियाँ</option>
                    <option value="UNPAID">उधार</option>
                    <option value="PARTIALLY_PAID">आंशिक जमा</option>
                    <option value="PAID">जमा पूर्ण</option>
                </select>
            </div>
            <div class="col-md-3 d-none" id="report-method-wrap">
                <label class="form-label" for="report-method">भुगतान माध्यम</label>
                <select class="form-select" id="report-method">
                    <option value="">सभी माध्यम</option>
                    <option value="CASH">नकद</option>
                    <option value="UPI">यूपीआई</option>
                    <option value="BANK">बैंक</option>
                    <option value="CHEQUE">चेक</option>
                </select>
            </div>
            <div class="col-md-3 d-none" id="report-payment-type-wrap">
                <label class="form-label" for="report-payment-type">भुगतान प्रकार</label>
                <select class="form-select" id="report-payment-type">
                    <option value="">सभी प्रकार</option>
                    <option value="NORMAL">सामान्य जमा</option>
                    <option value="REVERSAL">रिवर्सल</option>
                    <option value="SALE_DAY_AUTO">बिक्री के दिन स्वतः जमा</option>
                </select>
            </div>
        </div>
    </div>
    <div class="d-flex justify-content-end gap-2 p-3 border-bottom">
        <button class="btn btn-outline-success" id="report-export" type="button"
            data-api="{{ url('/api/v1/reports') }}" data-shop-name="{{ auth()->user()->shop?->name }}" data-user-role="{{ auth()->user()->role }}" disabled>
            <i class="ti ti-file-spreadsheet me-1" aria-hidden="true"></i> तालिका डाउनलोड
        </button>
        <button class="btn btn-outline-secondary" id="report-print" type="button"
            data-api="{{ url('/api/v1/reports') }}" data-shop-name="{{ auth()->user()->shop?->name }}" disabled>
            <i class="ti ti-printer me-1" aria-hidden="true"></i> प्रिंट / पीडीएफ
        </button>
    </div>
    <div id="report-summary" class="p-3 border-bottom" aria-live="polite"></div>
    <div id="report-feedback" class="px-3 pt-3" role="status" aria-live="polite"></div>
    <div class="table-responsive" id="report-table-wrap">
        <table class="table table-vcenter card-table">
            <thead id="report-head"></thead>
            <tbody id="report-body"><tr><td class="text-secondary p-4">रिपोर्ट देखने के लिए फ़िल्टर चुनें।</td></tr></tbody>
        </table>
    </div>
    <div id="report-pagination" class="financial-pagination customer-pagination-wrap d-flex flex-wrap align-items-center justify-content-between gap-3">
        <span class="customer-pagination-summary text-secondary small" id="report-page-info" aria-live="polite">कुल 0 में से 0–0 रिकॉर्ड</span>
        <div class="customer-pagination-controls d-flex flex-wrap align-items-center gap-3">
            <label class="customer-page-size d-flex align-items-center gap-2 text-secondary small">
                <span>प्रति पृष्ठ पंक्तियाँ</span>
                <select class="form-select form-select-sm" id="report-page-size" aria-label="प्रति पृष्ठ पंक्तियाँ">
                    <option value="10">10</option>
                    <option value="20" selected>20</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </label>
            <nav aria-label="Report pagination">
                <ul class="pagination mb-0" id="report-page-links"></ul>
            </nav>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const api = @json(url('/api/v1/reports'));
    const customersApi = @json(url('/api/v1/customers'));
    const role = @json(auth()->user()->role);
    const $ = (id) => document.getElementById(id);
    const state = { page: 1, perPage: 20, lastPage: 1, report: 'outstanding' };
    const money = (value) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(value || 0));
    const formatDate = (value) => {
        const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return match ? Number(match[3]) + '/' + Number(match[2]) + '/' + match[1] : safe(value);
    };
    const formatPeriod = (start, endExclusive) => {
        const end = String(endExclusive || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!end) return formatDate(start) + ' – ' + formatDate(endExclusive);
        const inclusiveEnd = new Date(Date.UTC(Number(end[1]), Number(end[2]) - 1, Number(end[3]) - 1));
        const endDate = inclusiveEnd.getUTCFullYear() + '-' +
            String(inclusiveEnd.getUTCMonth() + 1).padStart(2, '0') + '-' +
            String(inclusiveEnd.getUTCDate()).padStart(2, '0');
        return formatDate(start) + ' – ' + formatDate(endDate);
    };
    const formatRate = (value) => {
        const rate = Number(value);
        return Number.isFinite(rate) ? rate.toLocaleString('en-IN', { maximumFractionDigits: 2 }) + '% प्रतिमाह' : '—';
    };
    const safe = (value) => String(value ?? '—');
    const cell = (value, className = '') => '<td' + (className ? ' class="' + className + '"' : '') + '>' + safe(value).replace(/[&<>"']/g, (ch) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch])) + '</td>';
    const show = (id, yes) => $(id).classList.toggle('d-none', !yes);
    const saleStatusLabel = (value) => ({ UNPAID: 'उधार', PARTIALLY_PAID: 'आंशिक जमा', PAID: 'जमा पूर्ण' }[value] || value || '—');
    const paymentMethodLabel = (value) => ({ CASH: 'नकद', UPI: 'यूपीआई', BANK: 'बैंक', CHEQUE: 'चेक' }[value] || value || '—');
    const paymentTypeLabel = (value) => ({ NORMAL: 'सामान्य जमा', REVERSAL: 'जमा वापसी', SALE_DAY_AUTO: 'बिक्री के दिन स्वतः जमा' }[value] || value || '—');
    const reportStatusLabel = (value) => ({ active: 'सक्रिय', inactive: 'निष्क्रिय', ACTIVE: 'सक्रिय', INACTIVE: 'निष्क्रिय', COMPLETED: 'पूर्ण', PENDING: 'लंबित', FAILED: 'विफल' }[value] || value || '—');

    function configure() {
        const report = $('report-type').value;
        state.report = report;
        show('report-as-of-wrap', report === 'outstanding');
        show('report-from-wrap', report !== 'outstanding');
        show('report-to-wrap', report !== 'outstanding');
        show('report-status-wrap', report === 'sales');
        show('report-method-wrap', report === 'payments');
        show('report-payment-type-wrap', report === 'payments');
        if (report === 'interest' && role !== 'owner') $('report-type').value = 'outstanding';
    }

    function params() {
        const query = new URLSearchParams({ page: String(state.page), per_page: String(state.perPage) });
        const report = state.report;
        if (report === 'outstanding') {
            if (!$('report-as-of').value) throw new Error('कृपया As-of तारीख चुनें।');
            query.set('as_of', $('report-as-of').value);
        } else {
            if ($('report-from').value) query.set('from', $('report-from').value);
            if ($('report-to').value) query.set('to', $('report-to').value);
        }
        if ($('report-customer').value) query.set('customer_id', $('report-customer').value);
        if ($('report-village').value) query.set('village_code', $('report-village').value);
        if ($('report-search').value.trim() && report !== 'outstanding') query.set('q', $('report-search').value.trim());
        if (report === 'sales' && $('report-status').value) query.set('payment_status', $('report-status').value);
        if (report === 'payments') {
            if ($('report-method').value) query.set('payment_method', $('report-method').value);
            if ($('report-payment-type').value) query.set('payment_type', $('report-payment-type').value);
        }
        return query;
    }

    async function loadCustomers() {
        const select = $('report-customer');
        select.disabled = true;
        select.innerHTML = '<option value="">ग्राहक सूची लोड हो रही है…</option>';

        const customers = [];
        let page = 1;
        let lastPage = 1;

        do {
            const response = await fetch(customersApi + '?status=financial-history&pageSize=100&page=' + page, {
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'ग्राहक सूची लोड नहीं हो सकी।');
            customers.push(...(payload.data || []));
            lastPage = Number(payload.meta?.last_page || 1);
            page++;
        } while (page <= lastPage);

        select.innerHTML = '<option value="">सभी ग्राहक</option>';
        customers.forEach((customer) => {
            const name = customer.name_hi || customer.name_original || customer.name_en || 'ग्राहक';
            const details = [
                customer.customer_code ? 'ग्राहक कोड: ' + customer.customer_code : null,
                customer.mobile ? 'मोबाइल: ' + customer.mobile : null,
                'क्रमांक: ' + customer.id,
            ].filter(Boolean);
            const option = new Option(name + ' — ' + details.join(' · '), String(customer.id));
            option.dataset.search = [customer.mobile, customer.customer_code, customer.id].filter(Boolean).join(' ');
            select.add(option);
        });
        select.disabled = false;
        const search = $('report-customer-search');
        if (search) search.disabled = false;
    }

    function summaryCards(summary) {
        const labels = {
            gross_receipts: 'कुल उधारी प्राप्त',
            reversals: 'पेमेंट रीवर्सल',
            net_collection: 'कुल शुद्ध उधारी प्राप्त',
            replacement_count: 'बदली गई जमा',
            auto_settlements: 'बिक्री के नगद जमा',
        };
        const displayValue = (key, value) => key === 'replacement_count'
            ? safe(value)
            : (typeof value === 'string' && /^-?\d+\.\d{2}$/.test(value) ? money(value) : safe(value));
        const card = (key, value, color, extra = '') =>
            '<div class="rounded border p-3 ' + color + '" style="flex: 1 1 13rem; min-width: 13rem;">' +
                '<div class="small fw-medium">' + labels[key] + '</div>' +
                '<strong class="fs-5">' + displayValue(key, value) + '</strong>' +
                extra +
            '</div>';

        if (state.report === 'payments') {
            const hasFormula = ['gross_receipts', 'reversals', 'net_collection']
                .every((key) => Object.hasOwn(summary || {}, key));
            const autoSettlement = Object.hasOwn(summary || {}, 'auto_settlements')
                ? '<div class="mb-3">' +
                    card('auto_settlements', summary.auto_settlements, 'border-success-subtle bg-success-subtle text-success-emphasis') +
                  '</div>'
                : '';
            const replacementCount = Object.hasOwn(summary || {}, 'replacement_count')
                ? '<div class="small mt-1">बदली गई जमा: <strong>' + displayValue('replacement_count', summary.replacement_count) + '</strong></div>'
                : '';
            const formula = hasFormula
                ? '<div class="d-flex flex-wrap align-items-stretch gap-2">' +
                    card('gross_receipts', summary.gross_receipts, 'border-primary-subtle bg-primary-subtle text-primary-emphasis') +
                    '<div class="d-flex align-items-center justify-content-center px-1 fs-2 fw-bold text-secondary" aria-label="घटाएँ">−</div>' +
                    card('reversals', summary.reversals, 'border-danger-subtle bg-danger-subtle text-danger-emphasis', replacementCount) +
                    '<div class="d-flex align-items-center justify-content-center px-1 fs-2 fw-bold text-secondary" aria-label="बराबर">=</div>' +
                    card('net_collection', summary.net_collection, 'border-success-subtle bg-success-subtle text-success-emphasis') +
                  '</div>'
                : '<span class="text-secondary">कोई सारांश उपलब्ध नहीं।</span>';
            const explanation = '<div class="alert alert-info mb-0 mt-3" role="note"><strong>कुल उधारी प्राप्त</strong> में सामान्य जमा और बदली गई जमा से मिली नई रकम दोनों शामिल हैं। इसमें से जमा वापसी घटाने पर <strong>कुल शुद्ध उधारी प्राप्त</strong> होती है। बिक्री के साथ जमा इससे अलग दिखाई जाती है।</div>';
            $('report-summary').innerHTML = autoSettlement + formula + explanation;
            return;
        }

        const summaryLabels = {
            item_count: 'कुल गणना',
            posted_interest_total: 'कुल दर्ज लेट फीस',
        };
        $('report-summary').innerHTML = Object.entries(summary || {}).map(([key, value]) =>
            '<div class="d-inline-block me-4 mb-2"><div class="text-secondary small">' +
            (summaryLabels[key] || key) + '</div><strong>' + displayValue(key, value) + '</strong></div>'
        ).join('') || '<span class="text-secondary">कोई सारांश उपलब्ध नहीं।</span>';
    }

    function render(payload) {
        const report = state.report;
        let columns = [];
        let rows = payload.data || [];
        if (report === 'outstanding') {
            columns = ['ग्राहक', 'स्थिति', 'मूलधन', 'लेट फीस', 'कुल'];
            $('report-head').innerHTML = '<tr>' + columns.map((x) => '<th>' + x + '</th>').join('') + '</tr>';
            $('report-body').innerHTML = rows.map((r) => {
                const calculationDate = r.last_interest_calculation_date;
                const explanation = calculationDate
                    ? 'दिखाई गई लेट फीस की गणना दिनांक ' + formatDate(calculationDate) +
                        ' के अनुसार है। इस तारीख के बाद की बिक्री और बकाया पर नई लेट फीस की गणना इसमें शामिल नहीं है।'
                    : 'अभी तक लेट फीस की गणना नहीं हुई है।';
                const escapedExplanation = explanation.replace(/[&<>"']/g, (ch) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
                }[ch]));
                return '<tr>' +
                    cell(r.name_hi || r.name_original || r.name_en) + cell(r.deleted_at ? 'हटाया गया' : reportStatusLabel(r.status)) +
                    cell(money(r.principal)) + cell(money(r.interest)) + cell(money(r.total)) + '</tr>' +
                    '<tr><td colspan="5" class="text-danger small pt-0 pb-2">' + escapedExplanation + '</td></tr>';
            }).join('') || '<tr><td colspan="5" class="p-4 text-secondary">इस तारीख तक कोई वित्तीय इतिहास नहीं मिला।</td></tr>';
        } else if (report === 'sales') {
            columns = ['बिक्री नंबर', 'तारीख', 'ग्राहक', 'स्थिति', 'बिक्री राशि', 'जमा राशि', 'बाकी राशि'];
            $('report-head').innerHTML = '<tr>' + columns.map((x) => '<th>' + x + '</th>').join('') + '</tr>';
            $('report-body').innerHTML = rows.map((r) => '<tr>' + cell(r.sale_number) + cell(r.sale_date) +
                cell(r.customer_name_hi || r.customer_name || r.customer_name_en) + cell(saleStatusLabel(r.payment_status)) +
                cell(money(r.amount)) + cell(money(r.collected_amount)) + cell(money(r.remaining_amount)) + '</tr>').join('') ||
                '<tr><td colspan="7" class="p-4 text-secondary">कोई बिक्री रिकॉर्ड नहीं मिला।</td></tr>';
        } else if (report === 'payments') {
            columns = ['जमा नंबर', 'तारीख', 'ग्राहक', 'प्रकार', 'माध्यम', 'राशि', 'संदर्भ नंबर', 'विवरण', 'संबंधित जमा'];
            $('report-head').innerHTML = '<tr>' + columns.map((x) => '<th>' + x + '</th>').join('') + '</tr>';
            $('report-body').innerHTML = rows.map((r) => {
                const reversalDetails = r.reversal_payment_number
                    ? 'जमा वापसी: ' + r.reversal_payment_number + ' · तारीख: ' + r.reversal_payment_date +
                        ' · राशि: ' + money(r.reversal_amount) + ' · कारण: ' + (r.reversal_description || '—')
                    : '';
                const relatedPayment = [
                    reversalDetails,
                    r.replacement_for_payment_number ? 'पुरानी जमा: ' + r.replacement_for_payment_number : '',
                ].filter(Boolean).join(' · ') || '—';
                const reversed = Boolean(r.reversal_payment_number);
                const struck = reversed ? 'text-decoration-line-through' : '';
                const rowClass = reversed ? ' class="table-danger"' : '';
                const typeLabel = r.replacement_for_payment_number ? 'बदली गई जमा' : paymentTypeLabel(r.payment_type);
                return '<tr' + rowClass + '>' +
                    cell(r.payment_number, struck) + cell(r.payment_date, struck) +
                    cell(r.customer_name_hi || r.customer_name || r.customer_name_en, struck) +
                    cell(reversed ? typeLabel + ' · वापस' : typeLabel, struck) +
                    cell(paymentMethodLabel(r.payment_method), struck) + cell(money(r.amount), struck) +
                    cell(r.reference_number, struck) + cell(r.description, struck) + cell(relatedPayment) + '</tr>';
            }).join('') || '<tr><td colspan="9" class="p-4 text-secondary">कोई जमा रिकॉर्ड नहीं मिला।</td></tr>';
        } else {
            columns = ['ग्राहक', 'बिक्री', 'कारण / तारीख', 'गणना', 'गणना की अवधि', 'कुल दिन', 'लेट फीस दर', 'गणना का मूलधन', 'दर्ज लेट फीस'];
            $('report-head').innerHTML = '<tr>' + columns.map((x) => '<th>' + x + '</th>').join('') + '</tr>';
            $('report-body').innerHTML = rows.map((r) => '<tr>' + cell(r.customer_name_hi || r.customer_name || r.customer_name_en) +
                cell(r.sale_number) + cell(r.trigger_type === 'CUSTOMER_PAYMENT' ? 'ग्राहक से जमा मिलने पर / ' + formatDate(r.trigger_payment_date) : 'वार्षिक हिसाब') + cell(reportStatusLabel(r.run_status)) +
                cell(formatPeriod(r.interval_start_date, r.interval_end_date_exclusive)) + cell(r.actual_days) +
                cell(formatRate(r.monthly_rate_percent)) + cell(money(r.eligible_principal_basis)) + cell(money(r.posted_interest)) + '</tr>').join('') ||
                '<tr><td colspan="9" class="p-4 text-secondary">लेट फीस की कोई पूर्ण गणना नहीं मिली।</td></tr>';
        }
        if (report === 'sales') {
            const labels = {
                sale_count: 'कुल बिक्री (संख्या)',
                gross_sales: 'कुल बिक्री राशि',
                collected_amount: 'कुल जमा राशि',
                remaining_amount: 'कुल बाकी राशि',
                paid_sales_amount: 'पूर्ण जमा बिक्री का कुल मूल्य',
                partially_paid_sales_amount: 'आंशिक जमा बिक्री का कुल मूल्य',
                unpaid_sales_amount: 'बिना जमा बिक्री का कुल मूल्य',
            };
            $('report-summary').innerHTML = (Object.entries(payload.summary || {}).map(([key, value]) =>
                '<div class="d-inline-block me-4 mb-2"><div class="text-secondary small">' + (labels[key] || key) +
                '</div><strong>' + (key === 'sale_count' ? safe(value) : money(value)) + '</strong></div>'
            ).join('') || '<span class="text-secondary">कोई सारांश उपलब्ध नहीं।</span>') +
                '<div class="alert alert-info mb-0 mt-2" role="note"><i class="ti ti-info-circle me-1" aria-hidden="true"></i>इस बिक्री रजिस्टर में केवल बिक्री की मूल राशि का हिसाब दिखाया जाता है। जमा राशि और बाकी राशि में लेट फीस शामिल नहीं है। लेट फीस सहित ग्राहक का कुल बकाया देखने के लिए ग्राहक बकाया रिपोर्ट देखें।</div>';
        } else {
            summaryCards(payload.summary);
        }
        state.page = Number(payload.meta?.current_page || state.page);
        state.perPage = Number(payload.meta?.per_page || state.perPage);
        state.lastPage = Number(payload.meta?.last_page || 1);
        renderPagination(Number(payload.meta?.total || 0));
        $('report-print').disabled = false;
        $('report-export').disabled = false;
    }

    function renderPagination(total) {
        const page = state.page;
        const perPage = state.perPage;
        const lastPage = state.lastPage;
        const first = total === 0 ? 0 : ((page - 1) * perPage) + 1;
        const last = total === 0 ? 0 : Math.min(page * perPage, total);
        const links = [];

        const addPage = (number) => {
            links.push(
                '<li class="page-item' + (number === page ? ' active' : '') + '">' +
                '<a class="page-link" href="#" data-report-page="' + number + '"' +
                (number === page ? ' aria-current="page"' : '') + '>' + number + '</a></li>'
            );
        };
        const addEllipsis = () => {
            links.push('<li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>');
        };

        if (lastPage > 1) {
            links.push(
                '<li class="page-item' + (page <= 1 ? ' disabled' : '') + '">' +
                '<a class="page-link" href="#" data-report-page="' + (page - 1) + '"' +
                (page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '') +
                ' aria-label="पिछला पृष्ठ"><i class="ti ti-chevron-left" aria-hidden="true"></i></a></li>'
            );

            if (lastPage <= 7) {
                for (let number = 1; number <= lastPage; number++) addPage(number);
            } else {
                addPage(1);
                if (page > 3) addEllipsis();
                for (let number = Math.max(2, page - 1); number <= Math.min(lastPage - 1, page + 1); number++) {
                    addPage(number);
                }
                if (page < lastPage - 2) addEllipsis();
                addPage(lastPage);
            }

            links.push(
                '<li class="page-item' + (page >= lastPage ? ' disabled' : '') + '">' +
                '<a class="page-link" href="#" data-report-page="' + (page + 1) + '"' +
                (page >= lastPage ? ' aria-disabled="true" tabindex="-1"' : '') +
                ' aria-label="अगला पृष्ठ"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></li>'
            );
        }

        $('report-page-info').innerHTML = 'कुल ' + total + ' में से ' + first + '–' + last + ' रिकॉर्ड';
        $('report-page-size').value = String(perPage);
        $('report-page-links').innerHTML = links.join('');
    }

    async function load() {
        configure();
        $('report-feedback').textContent = 'रिपोर्ट लोड हो रही है…';
        $('report-load').disabled = true;
        try {
            const query = params();
            const response = await fetch(api + '/' + state.report + '?' + query.toString(), {
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'रिपोर्ट लोड नहीं हो सकी।');
            render(payload);
            $('report-feedback').textContent = '';
        } catch (error) {
            $('report-feedback').textContent = error.message;
            $('report-body').innerHTML = '';
            $('report-summary').innerHTML = '';
            $('report-page-links').innerHTML = '';
            $('report-page-info').textContent = 'कुल 0 में से 0–0 रिकॉर्ड';
            $('report-print').disabled = true;
            $('report-export').disabled = true;
        } finally {
            $('report-load').disabled = false;
        }
    }

    $('report-customer').addEventListener('change', () => { state.page = 1; });
    $('report-village').addEventListener('change', () => { state.page = 1; });
    $('report-type').addEventListener('change', () => { state.page = 1; configure(); });
    $('report-load').addEventListener('click', () => { state.page = 1; load(); });
    $('report-page-links').addEventListener('click', (event) => {
        const link = event.target.closest('[data-report-page]');
        if (!link) return;
        event.preventDefault();
        if (link.getAttribute('aria-disabled') === 'true') return;

        const requestedPage = Number(link.dataset.reportPage);
        if (!Number.isInteger(requestedPage) || requestedPage < 1 ||
            requestedPage > state.lastPage || requestedPage === state.page) return;

        state.page = requestedPage;
        load();
    });
    $('report-page-size').addEventListener('change', (event) => {
        const requestedSize = Number(event.target.value);
        if (![10, 20, 50, 100].includes(requestedSize)) return;

        state.perPage = requestedSize;
        state.page = 1;
        load();
    });
    loadCustomers().then(configure).catch((error) => {
        $('report-feedback').textContent = error.message;
        $('report-customer').innerHTML = '<option value="">ग्राहक सूची उपलब्ध नहीं</option>';
        $('report-customer-search').disabled = true;
    });
})();
</script>
@endpush
