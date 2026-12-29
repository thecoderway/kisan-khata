@extends('layouts.app')

@section('title', 'ग्राहक विवरण')
@section('page-title', 'ग्राहक विवरण')

@section('content')
    <div class="page-heading" data-customer-detail data-customer-index-url="{{ route('customers.index') }}">
        <div>
            <span class="eyebrow">ग्राहक विवरण</span>
            <h1>{{ $customer->name_hi ?: $customer->name_original }}{{ $location?->villageNameLocal || $location?->villageNameEnglish ? ' '.($location?->villageNameLocal ?: $location?->villageNameEnglish) : '' }}</h1>
            <p>{{ $customer->mobile ?: 'मोबाइल नंबर दर्ज नहीं है' }}</p>
            @if ($customer->status === 'inactive')
                <span class="badge bg-warning-lt">निष्क्रिय ग्राहक</span>
            @else
                <span class="badge bg-success-lt">सक्रिय ग्राहक</span>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('customers.index') }}" class="btn btn-outline-secondary">
                <i class="ti ti-arrow-left me-1" aria-hidden="true"></i> ग्राहक सूची
            </a>
            @can('update', $customer)
                <button type="button" class="btn btn-primary kk-primary"
                    data-customer-drawer
                    data-url="{{ route('customers.edit', [$customer, 'drawer' => 1]) }}"
                    data-title="ग्राहक संपादित करें"
                    data-width="wide">
                    <i class="ti ti-edit me-1"></i> संपादित करें
                </button>
            @endcan
            @if (in_array(auth()->user()->role, [\App\Models\User::ROLE_OWNER, \App\Models\User::ROLE_MANAGER], true))
                @if ($customer->status === 'active')
                    @can('deactivate', $customer)
                        <button type="button" class="btn btn-outline-warning"
                            data-customer-drawer
                            data-customer-lifecycle-action="deactivate"
                            data-url="{{ route('customers.index', ['drawer_action' => 'deactivate', 'drawer_customer_id' => $customer->id]) }}"
                            data-title="ग्राहक निष्क्रिय करें">
                            <i class="ti ti-user-off me-1"></i> निष्क्रिय करें
                        </button>
                    @endcan
                @else
                    @can('reactivate', $customer)
                        <button type="button" class="btn btn-outline-success"
                            data-customer-drawer
                            data-customer-lifecycle-action="reactivate"
                            data-url="{{ route('customers.index', ['drawer_action' => 'reactivate', 'drawer_customer_id' => $customer->id]) }}"
                            data-title="ग्राहक पुनः सक्रिय करें">
                            <i class="ti ti-user-check me-1"></i> पुनः सक्रिय करें
                        </button>
                    @endcan
                @endif
                @can('softDelete', $customer)
                    <button type="button" class="btn btn-outline-danger"
                        data-customer-drawer
                        data-customer-lifecycle-action="soft-delete"
                        data-url="{{ route('customers.index', ['drawer_action' => 'soft-delete', 'drawer_customer_id' => $customer->id]) }}"
                        data-title="ग्राहक हटाएँ करें">
                        <i class="ti ti-trash me-1"></i> Soft Delete
                    </button>
                @endcan
            @endif
        </div>
    </div>

    @if (session('status')) <div class="alert alert-success" role="status">{{ session('status') }}</div> @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <section data-customer-settlement-history
        data-ledger-url="{{ url('/api/v1/customers/'.$customer->getKey().'/ledger') }}"
        data-preview-url="{{ url('/api/v1/customers/'.$customer->getKey().'/balance-preview') }}">
        <div class="card mb-4 border-primary-subtle" data-balance-preview-card>
            <div class="card-body">
                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                    <div>
                        <h2 class="h3 mb-1">आज तक कितना बाकी है?</h2>
                        <p class="text-secondary small mb-0">मूल बकाया और आज तक की लेट फीस एक साथ देखें।</p>
                    </div>
                    <button type="button" class="btn btn-primary kk-primary" data-balance-preview-button>
                        <i class="ti ti-calculator me-1" aria-hidden="true"></i> आज तक का हिसाब देखें
                    </button>
                </div>
                <p class="small text-secondary mt-3 mb-0" data-balance-preview-status role="status" aria-live="polite">यह हिसाब देखने से खाते में कोई नई एंट्री नहीं होगी।</p>
                <div class="mt-3" data-balance-preview-result hidden aria-live="polite">
                    <div class="row g-3">
                        <div class="col-12 col-sm-6 col-lg-3"><div class="border rounded p-3 h-100"><div class="text-secondary small">खाते का मूलधन बकाया</div><strong class="fs-3" data-preview-principal>—</strong><div class="text-secondary small">पहले मूलधन में जोड़ी गई लेट फीस भी शामिल हो सकती है</div></div></div>
                        <div class="col-12 col-sm-6 col-lg-3"><div class="border rounded p-3 h-100"><div class="text-secondary small">पुरानी लेट फीस बाकी</div><strong class="fs-3 d-block" data-preview-posted-interest>—</strong><div class="text-secondary small mt-1">इस लेट फीस पर दोबारा लेट फीस नहीं लगेगी।</div></div></div>
                        <div class="col-12 col-sm-6 col-lg-3"><div class="border rounded p-3 h-100"><div class="text-secondary small">आज तक की अतिरिक्त लेट फीस</div><strong class="fs-3 text-warning" data-preview-estimated-interest>—</strong><div class="text-secondary small">अभी खाते में दर्ज नहीं है</div></div></div>
                        <div class="col-12 col-sm-6 col-lg-3"><div class="bg-success-lt rounded p-3 h-100"><div class="text-success small fw-semibold">आज तक कुल बाकी</div><strong class="fs-2 text-success" data-preview-total>—</strong></div></div>
                    </div>
                    <p class="text-secondary small mt-3 mb-0"><i class="ti ti-info-circle me-1" aria-hidden="true"></i> अतिरिक्त लेट फीस केवल हिसाब में दिखाई गई है। भुगतान दर्ज होने तक इसे खाते में नहीं जोड़ा जाएगा। <span data-preview-as-of></span></p>
                    <div class="mt-4" data-preview-sales-breakdown hidden>
                        <div class="border-top pt-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <h3 class="h3 mb-0">बिक्री के अनुसार पूरा हिसाब</h3>
                                <button type="button" class="btn btn-outline-primary btn-sm" data-preview-sales-toggle aria-expanded="false" aria-controls="customer-sale-breakdown-details">
                                    <i class="ti ti-eye me-1" aria-hidden="true"></i><span data-preview-sales-toggle-label>विवरण दिखाएँ</span>
                                </button>
                            </div>
                            <p class="text-secondary small mt-2 mb-0">हर बिक्री का बाकी मूलधन, पहले से जुड़ी लेट फीस और नई अनुमानित लेट फीस अलग-अलग देखें। नई लेट फीस खाते में दर्ज नहीं है।</p>
                            <div id="customer-sale-breakdown-details" data-preview-sales-details hidden class="mt-3">
                                <div data-preview-sales-list class="d-grid gap-3"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h2 mb-1">ग्राहक का पूरा हिसाब</h2>
                <p class="text-secondary small mb-0">हर वास्तविक ग्राहक भुगतान पर नया हिसाब-खंड बनेगा</p>
            </div>
        </div>
        <p class="text-secondary" data-settlement-status role="status" aria-live="polite">ग्राहक का पुराना हिसाब लोड हो रहा है…</p>
        <div data-settlement-sections></div>
    </section>
@endsection

@push('drawers')
    <x-ui.action-drawer id="customer-detail-action-drawer" title="ग्राहक कार्रवाई" width="wide">
        <x-slot:footer>
            <button type="button" class="btn btn-outline-secondary" data-drawer-close>रद्द करें</button>
            <button type="submit" form="customer-form" class="btn btn-primary kk-primary">सेव करें <i class="ti ti-check ms-1"></i></button>
        </x-slot:footer>
    </x-ui.action-drawer>
    <x-ui.action-drawer id="financial-action-drawer" title="वित्तीय कार्रवाई" width="wide">
        <x-slot:footer>
            <button type="button" class="btn btn-outline-secondary" data-drawer-close>रद्द करें</button>
            <button type="submit" form="financial-drawer-form" class="btn btn-primary kk-primary" data-financial-drawer-submit>सेव करें <i class="ti ti-check ms-1" aria-hidden="true"></i></button>
        </x-slot:footer>
    </x-ui.action-drawer>
@endpush

@push('scripts')
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        window.KKFinancialWorkspace = {
            section: 'customer-detail',
            role: @json(auth()->user()->role),
            api: @json(url('/api/v1')),
            csrf: @json(csrf_token()),
            shopName: @json(app(\App\Tenancy\CurrentShop::class)->require()->name),
            today: @json(now(app(\App\Tenancy\CurrentShop::class)->require()->timezone)->toDateString()),
        };
    </script>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (() => {
            const root = document.querySelector('[data-customer-settlement-history]');
            if (!root) return;

            const status = root.querySelector('[data-settlement-status]');
            const target = root.querySelector('[data-settlement-sections]');
            const endpoint = root.dataset.ledgerUrl;
            const previewEndpoint = root.dataset.previewUrl;
            const previewButton = root.querySelector('[data-balance-preview-button]');
            const previewStatus = root.querySelector('[data-balance-preview-status]');
            const previewResult = root.querySelector('[data-balance-preview-result]');
            const previewMoney = (value) => new Intl.NumberFormat('en-IN', {
                style: 'currency', currency: 'INR', minimumFractionDigits: 2,
            }).format(Number(value || 0));

            const salesBreakdownToggle = root.querySelector('[data-preview-sales-toggle]');
            const salesBreakdownDetails = root.querySelector('[data-preview-sales-details]');
            const salesBreakdownToggleLabel = root.querySelector('[data-preview-sales-toggle-label]');

            salesBreakdownToggle?.addEventListener('click', () => {
                const expanded = salesBreakdownToggle.getAttribute('aria-expanded') === 'true';
                salesBreakdownToggle.setAttribute('aria-expanded', String(!expanded));
                salesBreakdownDetails.hidden = expanded;
                salesBreakdownToggleLabel.textContent = expanded ? 'विवरण दिखाएँ' : 'विवरण छिपाएँ';
                salesBreakdownToggle.querySelector('i')?.classList.toggle('ti-eye', expanded);
                salesBreakdownToggle.querySelector('i')?.classList.toggle('ti-eye-off', !expanded);
            });

            const renderSalesBreakdown = (sales) => {
                const wrapper = root.querySelector('[data-preview-sales-breakdown]');
                const list = root.querySelector('[data-preview-sales-list]');
                list.replaceChildren();

                if (!sales.length) {
                    wrapper.hidden = true;
                    return;
                }

                sales.forEach((sale) => {
                    const card = makeElement('div', 'border rounded p-3');
                    const heading = makeElement('div', 'd-flex flex-column flex-md-row justify-content-between gap-2');
                    heading.append(
                        makeElement('div', 'fw-semibold', 'बिक्री दिनांक: ' + formatDate(sale.sale_date)),
                        makeElement('div', 'fw-semibold', 'नई अनुमानित लेट फीस: ' + previewMoney(sale.estimated_late_fee))
                    );
                    card.append(heading);

                    const amounts = makeElement('div', 'row g-2 mt-1');
                    [
                        ['बिक्री रकम', sale.sale_amount],
                        ['बाकी मूलधन*', sale.remaining_principal],
                        ['पुरानी लेट फीस बाकी', sale.posted_late_fee_outstanding],
                    ].forEach(([label, value]) => {
                        const column = makeElement('div', 'col-12 col-sm-4');
                        const amountBox = makeElement('div', 'bg-light rounded p-2 h-100');
                        amountBox.append(
                            makeElement('div', 'text-secondary small', label),
                            makeElement('div', 'fw-semibold', previewMoney(value))
                        );
                        column.append(amountBox);
                        amounts.append(column);
                    });
                    card.append(amounts);
                    card.append(makeElement('p', 'text-secondary small mt-2 mb-0',
                        '* पहले कभी लेट फीस मूलधन में जोड़ी गई हो, तो वह बाकी मूलधन में शामिल रहती है। पुरानी लेट फीस बाकी वाले हिस्से पर दोबारा लेट फीस नहीं लगती।'));

                    const details = document.createElement('details');
                    details.className = 'mt-3';
                    details.append(makeElement('summary', 'text-primary fw-semibold', 'लेट फीस कैसे निकली?'));

                    if (!sale.intervals || sale.intervals.length === 0) {
                        details.append(makeElement('p', 'small text-secondary mt-2 mb-0',
                            'इस बिक्री पर आज तक कोई नई लेट फीस अनुमानित नहीं है।'));
                    } else {
                        const tableWrap = makeElement('div', 'table-responsive mt-2');
                        const table = makeElement('table', 'table table-sm table-vcenter');
                        const thead = document.createElement('thead');
                        const header = document.createElement('tr');
                        ['लेट फीस की अवधि', 'मूलधन', 'मासिक दर', 'छूट', 'दिन', 'पूंजीकरण की सेटिंग', 'अनुमान'].forEach((label) => {
                            header.append(makeElement('th', 'text-nowrap', label));
                        });
                        thead.append(header);
                        table.append(thead);

                        const tbody = document.createElement('tbody');
                        sale.intervals.forEach((interval) => {
                            const row = document.createElement('tr');
                            const range = interval.actual_days > 0
                                ? formatDate(interval.chargeable_from) + ' से ' + formatDate(interval.chargeable_to)
                                : 'छूट अवधि / लागू नहीं';
                            [
                                range,
                                previewMoney(interval.principal_basis),
                                String(Number(interval.monthly_rate_percent)) + '%',
                                String(interval.grace_days) + ' दिन',
                                String(interval.actual_days),
                                interval.capitalization_enabled ? 'चालू' : 'बंद',
                                previewMoney(interval.estimated_late_fee),
                            ].forEach((value) => row.append(makeElement('td', 'text-nowrap', value)));
                            tbody.append(row);
                        });
                        table.append(tbody);
                        tableWrap.append(table);
                        details.append(tableWrap);
                        details.append(makeElement('p', 'text-secondary small mb-0',
                            'गिनती वास्तविक दिनों से होती है। पूंजीकरण की सेटिंग केवल उस अवधि की नीति बताती है; यह अनुमान कोई रकम खाते में नहीं जोड़ता।'));
                    }

                    card.append(details);
                    list.append(card);
                });

                wrapper.hidden = false;
            };

            previewButton?.addEventListener('click', async () => {
                previewButton.disabled = true;
                previewButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>हिसाब निकाला जा रहा है…';
                previewStatus.textContent = 'आज तक का हिसाब निकाला जा रहा है…';
                previewStatus.classList.remove('text-danger');
                previewResult.hidden = true;
                try {
                    const response = await fetch(previewEndpoint, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        cache: 'no-store',
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (!response.ok || !payload.data || payload.data.is_read_only !== true) {
                        throw new Error(payload.message || 'आज तक का हिसाब नहीं निकल सका।');
                    }
                    const data = payload.data;
                    root.querySelector('[data-preview-principal]').textContent = previewMoney(data.principal_outstanding);
                    root.querySelector('[data-preview-posted-interest]').textContent = previewMoney(data.posted_late_fee_outstanding);
                    root.querySelector('[data-preview-estimated-interest]').textContent = previewMoney(data.unposted_late_fee_estimate);
                    root.querySelector('[data-preview-total]').textContent = previewMoney(data.total_payable_estimate);
                    renderSalesBreakdown(data.sales_breakdown || []);
                    const [year, month, day] = data.as_of_date.split('-').map(Number);
                    root.querySelector('[data-preview-as-of]').textContent = 'हिसाब की तारीख: ' + new Date(year, month - 1, day).toLocaleDateString('hi-IN');
                    previewResult.hidden = false;
                    previewStatus.textContent = 'हिसाब तैयार है। इसे देखने से खाते में कोई बदलाव नहीं हुआ।';
                } catch (error) {
                    previewStatus.textContent = error.message || 'हिसाब नहीं निकल सका। दोबारा कोशिश करें।';
                    previewStatus.classList.add('text-danger');
                } finally {
                    previewButton.disabled = false;
                    previewButton.innerHTML = '<i class="ti ti-calculator me-1" aria-hidden="true"></i> दोबारा हिसाब देखें';
                }
            });

            const money = (value) => new Intl.NumberFormat('en-IN', {
                style: 'currency',
                currency: 'INR',
                minimumFractionDigits: 2,
            }).format(Number(value || 0));

            const formatDate = (value) => {
                if (!value) return '—';
                const [year, month, day] = value.split('-').map(Number);
                return new Date(year, month - 1, day).toLocaleDateString('en-IN');
            };

            const makeElement = (tag, className, content) => {
                const node = document.createElement(tag);
                if (className) node.className = className;
                if (content !== undefined) node.textContent = content;
                return node;
            };

            const describe = (row) => {
                switch (row.entry_kind) {
                    case 'SALE':
                        return ['उधार बिक्री', row.sale_number].filter(Boolean).join(' · ');
                    case 'INTEREST':
                        return row.sale_count > 0 ? 'लेट फीस (' + row.sale_count + ' बिक्री)' : 'लेट फीस';
                    case 'CAPITALIZATION':
                        return 'लेट फीस का मूलधन में समायोजन';
                    case 'PAYMENT':
                        return ['जमा भुगतान', row.payment_number].filter(Boolean).join(' · ');
                    case 'PAYMENT_REVERSAL':
                    case 'REVERSAL':
                        return ['भुगतान रिवर्सल', row.payment_number].filter(Boolean).join(' · ');
                    default:
                        return String(row.entry_kind || 'खाता प्रविष्टि').replaceAll('_', ' ');
                }
            };

            let currentSection = null;
            let awaitingSettlementAdjustments = false;

            const consumeRows = (rows, openingBalance) => {
                const completed = [];
                if (!currentSection) {
                    currentSection = {
                        openingBalance: String(openingBalance),
                        closingBalance: String(openingBalance),
                        rows: [],
                        payment: null,
                    };
                }

                rows.forEach((row) => {
                    const isSettlementAdjustment = ['INTEREST', 'CAPITALIZATION'].includes(row.entry_kind);

                    if (awaitingSettlementAdjustments && !isSettlementAdjustment) {
                        completed.push(currentSection);
                        currentSection = {
                            openingBalance: currentSection.closingBalance,
                            closingBalance: currentSection.closingBalance,
                            rows: [],
                            payment: null,
                        };
                        awaitingSettlementAdjustments = false;
                    }

                    currentSection.rows.push(row);
                    currentSection.closingBalance = String(row.total_balance ?? currentSection.closingBalance);

                    if (row.entry_kind === 'PAYMENT' && row.payment_type === 'NORMAL') {
                        currentSection.payment = row;
                        awaitingSettlementAdjustments = true;
                    }
                });

                return completed;
            };

            const renderSection = (section, index) => {
                const card = makeElement('section', 'content-card form-card mb-4');
                const heading = makeElement('div', 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-3');
                const title = makeElement('div');
                title.append(
                    makeElement('h3', 'h3 mb-1', 'हिसाब-खंड ' + (index + 1)),
                    makeElement('p', 'text-secondary small mb-0', 'पुराना बाकी: ' + money(section.openingBalance)),
                );
                heading.append(title, makeElement('span', section.payment ? 'badge bg-success-lt' : 'badge bg-primary-lt',
                    section.payment ? 'भुगतान पर बंद' : 'वर्तमान हिसाब-खंड'));
                card.append(heading);

                if (!section.rows.length) {
                    card.append(makeElement('p', 'text-secondary mb-3', 'अभी इस खंड में कोई नई प्रविष्टि नहीं है।'));
                } else {
                    const responsive = makeElement('div', 'table-responsive d-none d-md-block');
                    const table = makeElement('table', 'table table-vcenter table-hover');
                    const thead = document.createElement('thead');
                    const header = document.createElement('tr');
                    ['तारीख', 'विवरण', 'डेबिट', 'जमा', 'बाकी'].forEach((label) => header.append(makeElement('th', '', label)));
                    thead.append(header);

                    const tbody = document.createElement('tbody');
                    section.rows.forEach((row) => {
                        const tr = document.createElement('tr');
                        if (row === section.payment) tr.className = 'table-success';
                        tr.append(
                            makeElement('td', 'text-nowrap', formatDate(row.effective_date)),
                            makeElement('td', '', describe(row)),
                            makeElement('td', 'text-nowrap text-end', Number(row.debit || 0) ? money(row.debit) : '—'),
                            makeElement('td', 'text-nowrap text-end', Number(row.credit || 0) ? money(row.credit) : '—'),
                            makeElement('td', 'text-nowrap text-end fw-semibold', money(row.total_balance)),
                        );
                        tbody.append(tr);
                    });

                    table.append(thead, tbody);
                    responsive.append(table);
                    card.append(responsive);

                    const mobileRows = makeElement('div', 'd-md-none');
                    section.rows.forEach((row) => {
                        const item = makeElement('article', 'border rounded-3 p-3 mb-2');
                        const top = makeElement('div', 'd-flex justify-content-between align-items-start gap-2 mb-2');
                        top.append(
                            makeElement('span', 'text-secondary small', formatDate(row.effective_date)),
                            makeElement('strong', 'text-nowrap', money(row.total_balance)),
                        );
                        item.append(top, makeElement('div', 'fw-semibold mb-2', describe(row)));
                        const amounts = makeElement('div', 'd-flex flex-wrap gap-3 small');
                        amounts.append(
                            makeElement('span', 'text-danger', 'डेबिट: ' + (Number(row.debit || 0) ? money(row.debit) : '—')),
                            makeElement('span', 'text-success', 'जमा: ' + (Number(row.credit || 0) ? money(row.credit) : '—')),
                        );
                        item.append(amounts);
                        if (row.sale_id) {
                            const detail = makeElement('button', 'btn btn-outline-primary btn-sm mt-3', 'बिक्री देखें');
                            detail.type = 'button';
                            detail.dataset.financialDetailAction = 'view-sale';
                            detail.dataset.id = String(row.sale_id);
                            item.append(detail);
                        } else if (row.payment_id) {
                            const detail = makeElement('button', 'btn btn-outline-primary btn-sm mt-3', 'भुगतान देखें');
                            detail.type = 'button';
                            detail.dataset.financialDetailAction = 'view-payment';
                            detail.dataset.id = String(row.payment_id);
                            item.append(detail);
                        }
                        mobileRows.append(item);
                    });
                    card.append(mobileRows);
                }

                const footer = makeElement('div', 'border-top pt-3 d-flex justify-content-between align-items-center gap-2');
                footer.append(
                    makeElement('span', 'text-secondary small', section.payment ? 'भुगतान के बाद बाकी' : 'वर्तमान बाकी'),
                    makeElement('strong', 'fs-3', money(section.closingBalance)),
                );
                card.append(footer);
                target.append(card);
            };

            let page = 1;
            let lastPage = 1;
            let totalRows = 0;
            let sectionCount = 0;
            let loading = false;
            let loadMoreButton;

            const loadHistory = async () => {
                if (loading || page > lastPage) return;
                loading = true;
                if (loadMoreButton) loadMoreButton.disabled = true;
                status.textContent = page === 1 ? 'ग्राहक का हिसाब लोड हो रहा है…' : 'पुरानी प्रविष्टियाँ लोड हो रही हैं…';

                try {
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('per_page', '100');
                    url.searchParams.set('page', String(page));
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (!response.ok || !Array.isArray(payload.data) || !payload.meta) {
                        throw new Error(payload.message || 'ग्राहक का हिसाब लोड नहीं हो सका।');
                    }

                    const openingBalance = payload.meta.opening_balance?.total ?? '0.00';
                    const sections = consumeRows(payload.data, openingBalance);
                    totalRows += payload.data.length;
                    lastPage = Number(payload.meta.last_page || 1);
                    page += 1;

                    if (page > lastPage) {
                        if (currentSection?.rows.length) {
                            sections.push(currentSection);
                            if (awaitingSettlementAdjustments) {
                                sections.push({
                                    openingBalance: currentSection.closingBalance,
                                    closingBalance: currentSection.closingBalance,
                                    rows: [],
                                    payment: null,
                                });
                            }
                        } else if (totalRows === 0) {
                            sections.push({
                                openingBalance: String(openingBalance),
                                closingBalance: String(openingBalance),
                                rows: [],
                                payment: null,
                            });
                        }
                        currentSection = null;
                        loadMoreButton.hidden = true;
                    } else {
                        loadMoreButton.hidden = false;
                        loadMoreButton.disabled = false;
                    }

                    sections.forEach((section) => renderSection(section, sectionCount++));
                    status.textContent = totalRows
                        ? (page <= lastPage
                            ? 'अब तक ' + totalRows + ' प्रविष्टियाँ दिखाई गई हैं।'
                            : 'कुल ' + totalRows + ' ledger प्रविष्टियाँ दिखाई गई हैं।')
                        : 'अभी इस ग्राहक का कोई बिक्री या भुगतान इतिहास उपलब्ध नहीं है।';
                } catch (error) {
                    status.textContent = error.message || 'ग्राहक का हिसाब लोड नहीं हो सका। पेज रीफ़्रेश करके दोबारा प्रयास करें।';
                    status.classList.add('text-danger');
                    if (loadMoreButton) loadMoreButton.disabled = false;
                } finally {
                    loading = false;
                }
            };

            loadMoreButton = makeElement('button', 'btn btn-outline-primary w-100 mb-4', 'और पुराना हिसाब देखें');
            loadMoreButton.type = 'button';
            loadMoreButton.hidden = true;
            loadMoreButton.addEventListener('click', loadHistory);
            root.append(loadMoreButton);
            loadHistory();
        })();
    </script>
@endpush
