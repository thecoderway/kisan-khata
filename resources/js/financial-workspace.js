import { customerDisplayLabels, fetchFinancialCustomers } from './financial-customer-directory';
import { fetchAllLedgerPages } from './financial-ledger-print';
import { syncVillageFilterLabel } from './village-filter';
import { dispatchFinancialAction } from './financial-action-dispatch';
import { fetchAllRegisterPages, buildFinancialRegisterPrintHtml } from './financial-report-print';
import { buildFinancialReportCsv } from './financial-report-export';
import { financialDateRange } from './financial-date-range';
import { calculateSaleProductTotalCents } from './sale-product-calculation';

const config = window.KKFinancialWorkspace;
const root = document.getElementById('financial-results');
const feedback = document.getElementById('financial-feedback');
const summaryRoot = document.getElementById('financial-summary');
const exportButton = document.getElementById('financial-export');
const printButton = document.getElementById('financial-print');
const section = config?.section;
const api = config?.api;
const csrf = config?.csrf;
const filtersForm = document.getElementById('financial-filters');
const getDrawerRoot = () => document.querySelector('#financial-action-drawer')?.closest('.kk-drawer-root');
let customers = [];
let currentShopPolicy = null;
let interestHistoryPage = 1;
let interestHistoryPageSize = 20;
let currentPage = 1;
let pageSize = 20;
let lastPage = 1;
let activeController = null;
let debounceTimer = null;
let composing = false;
let lastLoadedQuery = null;
let activeQuery = null;

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
}[char]));
const money = (value) => new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 }).format(Number(value || 0));
const date = (value) => value ? new Date(value).toLocaleDateString('en-IN') : '—';
const saleStatusLabel = (value) => ({
    UNPAID: 'उधार',
    PARTIALLY_PAID: 'आंशिक जमा',
    PAID: 'जमा पूर्ण',
}[value] || value);
const paymentMethodLabel = (value) => ({
    CASH: 'नकद',
    UPI: 'यूपीआई',
    BANK: 'बैंक',
    CHEQUE: 'चेक',
}[value] || value || '—');
const customerLifecycleLabel = (customer) => {
    if (!customer) return '';
    if (customer.deleted_at) return ' <span class="badge bg-secondary-lt">हटाया गया</span>';
    if (customer.status === 'inactive') return ' <span class="badge bg-warning-lt">निष्क्रिय</span>';
    return '';
};
const financialComponentLabel = (value) => ({ PRINCIPAL: 'मूलधन', INTEREST: 'लेट फीस', MIXED: 'मूलधन + लेट फीस' }[value] || value || '—');
const policyStatusLabel = (value) => ({ COMPLETED: 'पूर्ण', PENDING: 'लंबित', FAILED: 'विफल', ACTIVE: 'सक्रिय', INACTIVE: 'निष्क्रिय' }[value] || value || '—');
const waterfallLabel = (value) => ({ PRINCIPAL_FIRST: 'पहले मूलधन', INTEREST_FIRST: 'पहले लेट फीस' }[value] || value || '—');
const entryKindLabel = (value) => ({ SALE: 'उधार बिक्री', PAYMENT: 'जमा', PAYMENT_REVERSAL: 'जमा वापसी', REVERSAL: 'जमा वापसी', INTEREST: 'लेट फीस', INTEREST_CALCULATION: 'लेट फीस', INTEREST_ADJUSTMENT: 'लेट फीस में सुधार', INTEREST_SETTLEMENT: 'लेट फीस का वार्षिक हिसाब', CAPITALIZATION: 'लेट फीस का मूलधन में समायोजन', OPENING_BALANCE: 'प्रारंभिक शेष' }[value] || (String(value || '').startsWith('INTEREST') ? 'लेट फीस' : String(value || '—').replaceAll('_', ' ')));
const ledgerDisplayRows = (entries = []) => {
    const rows = entries
        .filter((entry) => entry.entry_kind !== 'CAPITALIZATION')
        .map((entry) => ({ ...entry }));
    const consumedPayments = new Set();

    rows.forEach((sale) => {
        if (sale.entry_kind !== 'SALE' || Number(sale.debit) <= 0 || !sale.sale_id) return;

        if (sale.sale_payment_choice !== 'PAID') return;

        sale.display_label = 'नगद बिक्री';

        const payment = rows.find((entry) =>
            entry.entry_kind === 'PAYMENT'
            && !consumedPayments.has(entry.id)
            && entry.payment_type === 'SALE_DAY_AUTO'
            && entry.effective_date === sale.effective_date
            && (entry.sale_ids || []).some((saleId) => Number(saleId) === Number(sale.sale_id))
            && Number(entry.credit).toFixed(2) === Number(sale.debit).toFixed(2)
        );
        if (!payment) return;

        sale.credit = payment.credit;
        sale.total_balance = payment.total_balance;
        sale.principal_balance = payment.principal_balance;
        sale.interest_balance = payment.interest_balance;
        sale.ledger_entry_ids = [...(sale.ledger_entry_ids || []), ...(payment.ledger_entry_ids || [])];
        consumedPayments.add(payment.id);
    });

    return rows.filter((entry) => !consumedPayments.has(entry.id));
};
const decimalToCents = (value) => {
    const [whole, fraction = ''] = String(value ?? '0').split('.');
    const sign = whole.startsWith('-') ? -1n : 1n;
    const absoluteWhole = whole.replace(/^-/, '');
    return sign * ((BigInt(absoluteWhole || '0') * 100n) + BigInt((fraction + '00').slice(0, 2)));
};
const centsToDecimal = (value) => {
    const sign = value < 0n ? '-' : '';
    const absolute = value < 0n ? -value : value;
    return sign + (absolute / 100n).toString() + '.' + (absolute % 100n).toString().padStart(2, '0');
};
const groupSaleBreakdown = (items = []) => {
    const groups = new Map();

    items.forEach((item) => {
        const key = JSON.stringify([
            item.interval_start_date ?? null,
            item.interval_end_date_exclusive ?? null,
            Number(item.actual_days ?? 0),
        ]);
        const group = groups.get(key) || {
            interval_start_date: item.interval_start_date,
            interval_end_date_exclusive: item.interval_end_date_exclusive,
            actual_days: item.actual_days,
            sale_ids: [],
            eligible_principal_cents: 0n,
            posted_interest_cents: 0n,
        };

        if (item.sale_id !== null && item.sale_id !== undefined && !group.sale_ids.includes(Number(item.sale_id))) {
            group.sale_ids.push(Number(item.sale_id));
        }
        group.eligible_principal_cents += decimalToCents(item.eligible_principal_basis);
        group.posted_interest_cents += decimalToCents(item.posted_interest);
        groups.set(key, group);
    });

    return [...groups.values()].map((group) => ({
        ...group,
        sale_ids: group.sale_ids,
        eligible_principal_basis: centsToDecimal(group.eligible_principal_cents),
        posted_interest: centsToDecimal(group.posted_interest_cents),
    }));
};
const paymentTypeLabel = (value) => ({
    NORMAL: 'सामान्य जमा',
    SALE_DAY_AUTO: 'बिक्री के साथ नगद जमा',
    REVERSAL: 'रिवर्सल',
}[value] || value);
const paymentTypeBadgeClass = (value) => ({
    NORMAL: 'success',
    SALE_DAY_AUTO: 'info',
    REVERSAL: 'danger',
}[value] || 'secondary');
const interestPaymentStatusLabel = (payment) => ({
    NORMAL: 'सामान्य जमा',
    SALE_DAY_AUTO: 'बिक्री के साथ नगद जमा',
    REVERSED: 'रिवर्स किया गया',
    REPLACED: 'रिवर्स करके नई जमा से बदला गया',
    REVERSAL: 'रिवर्सल जमा',
    REPLACEMENT: 'बदली हुई नई जमा',
}[payment?.status] || paymentTypeLabel(payment?.payment_type) || 'जमा');
const interestPaymentStatusClass = (status) => ({
    NORMAL: 'success',
    SALE_DAY_AUTO: 'info',
    REVERSED: 'danger',
    REPLACED: 'warning',
    REVERSAL: 'danger',
    REPLACEMENT: 'info',
}[status] || 'secondary');
const renderInterestPayment = (payment) => {
    if (!payment) return '<span class="text-secondary">इस गणना से संबंधित जमा उपलब्ध नहीं है।</span>';
    const related = [
        payment.original ? 'मूल जमा #' + esc(payment.original.id) + ' · ' + esc(payment.original.number || '—') : '',
        payment.reversal ? 'रिवर्सल #' + esc(payment.reversal.id) + ' · ' + esc(payment.reversal.number || '—') : '',
        payment.replacement ? 'नई जमा #' + esc(payment.replacement.id) + ' · ' + esc(payment.replacement.number || '—') : '',
    ].filter(Boolean).join(' · ');
    return '<div class="interest-history-payment"><strong>#' + esc(payment.id) + ' · ' + esc(payment.number || '—') + '</strong>' +
        '<div class="text-secondary small">' + date(payment.date) + ' · ' + money(payment.amount) + '</div>' +
        '<div class="d-flex flex-wrap gap-1 mt-1"><span class="badge bg-' + interestPaymentStatusClass(payment.status) + '-lt">' + esc(interestPaymentStatusLabel(payment)) + '</span>' +
        '<span class="badge bg-' + paymentTypeBadgeClass(payment.payment_type) + '-lt">' + esc(paymentTypeLabel(payment.payment_type)) + '</span></div>' +
        (related ? '<div class="text-secondary small mt-1">' + related + '</div>' : '') + '</div>';
};
const showMessage = (message, kind = 'success') => {
    window.dispatchEvent(new CustomEvent('kk-toast:show', {
        detail: { message, variant: kind === 'error' ? 'error' : 'success' },
    }));
};
const request = async (path, options = {}) => {
    const response = await fetch(api + path, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf,
            ...(options.headers || {}),
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const errors = Object.values(payload.errors || {}).flat().join(' ');
        throw new Error(errors || payload.message || 'अनुरोध पूरा नहीं हो सका।');
    }
    return payload;
};

const updatePeriodDateFields = () => {
    const period = filtersForm?.elements.namedItem('period') || document.getElementById('financial-period');
    if (!period) return;

    const isCustom = period.value === 'custom';
    const customDateFields = filtersForm?.querySelectorAll('[data-financial-custom-date]')
        || document.querySelectorAll('[data-financial-custom-date]');
    customDateFields.forEach((field) => {
        field.hidden = !isCustom;
    });

    if (isCustom) return;

    const range = financialDateRange(period.value || 'last_6_months');
    if (!range) return;
    ['from', 'to'].forEach((name) => {
        const field = filtersForm?.elements.namedItem(name) || document.getElementById('financial-' + name);
        if (field) field.value = range[name];
    });
};

const readUrlState = () => {
    const url = new URL(window.location.href);
    currentPage = Math.max(1, Number(url.searchParams.get('page') || 1));
    pageSize = [10, 20, 50, 100].includes(Number(url.searchParams.get('per_page'))) ? Number(url.searchParams.get('per_page')) : 20;
    if (filtersForm) {
        const period = filtersForm.elements.namedItem('period');
        if (period) {
            period.value = url.searchParams.get('period')
                || (url.searchParams.has('from') || url.searchParams.has('to') ? 'custom' : 'last_6_months');
        }
        for (const name of ['q', 'from', 'to', 'village_code', 'payment_status', 'payment_method', 'sort']) {
            const input = filtersForm.elements.namedItem(name);
            if (input) {
                input.value = url.searchParams.has(name)
                    ? (url.searchParams.get(name) || '')
                    : (name === 'sort' ? 'date_desc' : '');
            }
        }
        updatePeriodDateFields();
        syncVillageFilterLabel(
            document.querySelector('[data-village-select="financial-village"]'),
            filtersForm.elements.namedItem('village_code'),
        );
    } else {
        const period = document.getElementById('financial-period');
        if (period) {
            period.value = url.searchParams.get('period')
                || (url.searchParams.has('from') || url.searchParams.has('to') ? 'custom' : 'last_6_months');
        }
        for (const name of ['from', 'to', 'action']) {
            const input = document.getElementById('financial-' + name);
            if (input) input.value = url.searchParams.get(name) || '';
        }
        updatePeriodDateFields();
    }
};
const buildQuery = () => {
    const params = new URLSearchParams();
    params.set('page', String(currentPage));
    params.set('per_page', String(pageSize));
    if (filtersForm) {
        for (const [key, value] of new FormData(filtersForm).entries()) {
            const normalized = String(value).trim();
            if (normalized && key !== 'per_page' && key !== 'period') params.set(key, normalized);
        }
    } else {
        for (const name of ['from', 'to', 'action']) {
            const value = document.getElementById('financial-' + name)?.value.trim();
            if (value) params.set(name, value);
        }
    }
    return params.toString();
};
const syncUrl = (mode = 'replace') => {
    const url = new URL(window.location.href);
    url.search = buildQuery();
    const period = filtersForm?.elements.namedItem('period') || document.getElementById('financial-period');
    if (period) url.searchParams.set('period', period.value);
    if (mode === 'push') window.history.pushState({}, '', url);
    else if (mode === 'replace') window.history.replaceState({}, '', url);
};
const renderTable = (headers, rows, emptyTitle = 'कोई रिकॉर्ड नहीं मिला', emptyDescription = 'चुने गए फ़िल्टर के अनुसार कोई डेटा उपलब्ध नहीं है।') => {
    if (!rows.length) {
        root.innerHTML = '<div class="empty-state"><i class="ti ti-inbox" aria-hidden="true"></i><h3>' + esc(emptyTitle) + '</h3><p>' + esc(emptyDescription) + '</p></div>';
        return;
    }
    root.innerHTML = '<div class="kk-data-table-wrap' + (section === 'sales' ? ' financial-sales-desktop' : section === 'payments' ? ' financial-payments-desktop' : section === 'cash-movements' ? ' financial-cash-movements-desktop' : section === 'ledger' ? ' financial-ledger-desktop' : '') + '" role="region" aria-label="वित्तीय रिकॉर्ड" tabindex="0"><table class="table table-vcenter financial-table"><thead><tr>' +
        headers.map((header) => '<th scope="col">' + esc(header) + '</th>').join('') +
        '</tr></thead><tbody>' + rows.map((item) => {
            const row = Array.isArray(item) ? item : item.cells;
            return '<tr>' + row.map((cell) => '<td>' + cell + '</td>').join('') + '</tr>' +
                (Array.isArray(item) || !item.after ? '' : item.after);
        }).join('') +
        '</tbody></table></div>';
};
const renderPagination = (meta = {}) => {
    const page = Number(meta.current_page || 1);
    const perPage = Number(meta.per_page || pageSize);
    const total = Number(meta.total || 0);
    lastPage = Math.max(1, Number(meta.last_page || Math.ceil(total / perPage)));
    const first = total === 0 ? 0 : ((page - 1) * perPage) + 1;
    const last = total === 0 ? 0 : Math.min(page * perPage, total);
    const pageItems = [];
    const pageHref = (number) => {
        const url = new URL(window.location.href);
        url.searchParams.set('page', String(number));
        url.searchParams.set('per_page', String(perPage));
        return esc(url.pathname + url.search);
    };
    const addPage = (number) => pageItems.push(
        '<li class="page-item' + (number === page ? ' active' : '') + '">' +
        '<a class="page-link" href="' + pageHref(number) + '" data-financial-page="' + number + '"' +
        (number === page ? ' aria-current="page"' : '') + '>' + number + '</a></li>'
    );
    const addEllipsis = () => pageItems.push(
        '<li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>'
    );

    if (lastPage <= 7) {
        for (let number = 1; number <= lastPage; number += 1) addPage(number);
    } else {
        addPage(1);
        if (page > 3) addEllipsis();
        const rangeStart = Math.max(2, page - 1);
        const rangeEnd = Math.min(lastPage - 1, page + 1);
        for (let number = rangeStart; number <= rangeEnd; number += 1) addPage(number);
        if (page < lastPage - 2) addEllipsis();
        addPage(lastPage);
    }

    root.insertAdjacentHTML('beforeend',
        '<div class="financial-pagination customer-pagination-wrap d-flex flex-wrap align-items-center justify-content-between gap-3">' +
        '<span class="customer-pagination-summary text-secondary small" aria-live="polite">कुल ' + total + ' में से ' + first + '–' + last + ' रिकॉर्ड</span>' +
        '<div class="customer-pagination-controls d-flex flex-wrap align-items-center gap-3">' +
        '<label class="customer-page-size d-flex align-items-center gap-2 text-secondary small"><span>प्रति पृष्ठ पंक्तियाँ</span><select class="form-select form-select-sm" data-financial-page-size aria-label="प्रति पृष्ठ पंक्तियाँ">' +
        [10, 20, 50, 100].map((size) => '<option value="' + size + '"' + (size === perPage ? ' selected' : '') + '>' + size + '</option>').join('') +
        '</select></label><nav aria-label="वित्तीय रिकॉर्ड के पृष्ठ"><ul class="pagination">' +
        '<li class="page-item' + (page <= 1 ? ' disabled' : '') + '"><a class="page-link" href="' + (page <= 1 ? '#' : pageHref(page - 1)) + '" data-financial-page="' + (page - 1) + '"' + (page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '') + ' aria-label="पिछला पृष्ठ"><i class="ti ti-chevron-left" aria-hidden="true"></i></a></li>' +
        pageItems.join('') +
        '<li class="page-item' + (page >= lastPage ? ' disabled' : '') + '"><a class="page-link" href="' + (page >= lastPage ? '#' : pageHref(page + 1)) + '" data-financial-page="' + (page + 1) + '"' + (page >= lastPage ? ' aria-disabled="true" tabindex="-1"' : '') + ' aria-label="अगला पृष्ठ"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></li>' +
        '</ul></nav></div></div>');
};
const customerDirectoryMode = () => ['ledger', 'reconciliation', 'interest-history'].includes(section)
    ? 'history'
    : section === 'interest' ? 'policy' : 'transaction';
const customerSelectIds = () => ['ledger', 'reconciliation'].includes(section)
    ? ['financial-customer']
    : section === 'interest' ? ['interest-customer']
        : section === 'interest-history' ? ['interest-history-customer'] : [];
const updateLedgerFilterSummary = () => {
    if (section !== 'ledger') return;
    const summary = document.getElementById('financial-ledger-filter-summary');
    const customer = document.getElementById('financial-customer');
    const period = document.getElementById('financial-period');
    if (!summary || !period) return;

    const customerLabel = customer?.selectedOptions?.[0]?.textContent?.trim() || 'ग्राहक नहीं चुना';
    const periodLabel = period.selectedOptions?.[0]?.textContent?.trim() || 'अवधि नहीं चुनी';
    const from = document.getElementById('financial-from')?.value;
    const to = document.getElementById('financial-to')?.value;
    const rangeLabel = period.value === 'custom'
        ? [from ? date(from) : 'शुरुआत', to ? date(to) : 'आज तक'].join(' – ')
        : periodLabel;

    summary.textContent = customerLabel + ' · ' + rangeLabel;
};
const customerOptionMarkup = (records, mode) => {
    const labels = customerDisplayLabels(records, { includeStatus: mode !== 'transaction' });
    return records.map((customer, index) =>
        '<option value="' + esc(customer.id) + '" data-search="' +
        esc([customer.mobile, customer.customer_code, customer.id].filter(Boolean).join(' ')) + '">' +
        esc(labels[index]) + '</option>'
    ).join('');
};
const loadCustomers = async () => {
    const mode = customerDirectoryMode();
    customers = await fetchFinancialCustomers(request, mode, {
        pageSize: 100,
        allPages: !['ledger', 'reconciliation'].includes(section),
    });
    customerSelectIds().forEach((selectId) => {
        const select = document.getElementById(selectId);
        if (select) {
            select.innerHTML = '<option value="">ग्राहक चुनें</option>' + customerOptionMarkup(customers, mode);
        }
    });
    updateLedgerFilterSummary();
};
const customerOptions = () => customerOptionMarkup(customers, 'transaction');

const customerSearchControllers = new WeakMap();
const customerSearchTimers = new WeakMap();
document.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-customer-filter-search]');
    if (!input || !root) return;
    const select = document.getElementById(input.dataset.customerSelect || '');
    if (!select) return;

    const previousTimer = customerSearchTimers.get(input);
    if (previousTimer) window.clearTimeout(previousTimer);
    customerSearchControllers.get(input)?.abort();

    const query = input.value.trim();
    const mode = customerDirectoryMode();
    customerSearchTimers.set(input, window.setTimeout(async () => {
        const controller = new AbortController();
        customerSearchControllers.set(input, controller);
        try {
            const results = await fetchFinancialCustomers(request, mode, {
                query,
                pageSize: 20,
                signal: controller.signal,
            });
            if (controller.signal.aborted || !input.isConnected || !select.isConnected) return;

            const selectedValue = select.value;
            const selected = select.selectedOptions?.[0];
            const selectedMarkup = selected?.value && !results.some((customer) => String(customer.id) === selected.value)
                ? '<option value="' + esc(selected.value) + '" data-search="' + esc(selected.dataset.search || '') + '">' + esc(selected.textContent) + '</option>'
                : '';
            select.innerHTML = '<option value="">ग्राहक चुनें</option>' +
                customerOptionMarkup(results, mode) + selectedMarkup;
            select.value = selectedValue;
            input.dataset.customerRemoteResults = 'true';
            input.dispatchEvent(new Event('customer-options-updated'));
        } catch (error) {
            if (error.name !== 'AbortError' && !controller.signal.aborted) {
                showMessage('ग्राहक खोज नहीं हो सकी। कृपया दोबारा प्रयास करें।', 'error');
            }
        }
    }, query ? 250 : 0));
});

let saleProductCatalog = [];
let saleItemRowIndex = 0;
const loadSaleProductCatalog = async () => {
    const products = [];
    let page = 1;
    let lastPage = 1;
    do {
        const payload = await request('/products?status=active&pageSize=100&page=' + page);
        products.push(...(payload.data || []));
        lastPage = Number(payload.meta?.last_page || 1);
        page += 1;
    } while (page <= lastPage);
    const stock = await request('/inventory/product-stock-summary');
    const availableById = new Map((stock.data || []).map((item) => [Number(item.product_id), Number(item.available_quantity || 0)]));
    saleProductCatalog = products.filter((product) =>
        product.is_active && Number(product.selling_price) > 0 && availableById.get(Number(product.id)) > 0
    );
};
const saleProductOptions = () => '<option value="">उत्पाद चुनें</option>' + saleProductCatalog.map((product) =>
    '<option value="' + esc(product.id) + '" data-price="' + esc(product.selling_price) + '">' +
    esc(product.name) + ' · ' + esc(product.unit?.name || 'इकाई नहीं') + ' · ' + money(product.selling_price) + '</option>'
).join('');
const saleRowsTotalCents = (form) => calculateSaleProductTotalCents(
    [...form.querySelectorAll('[data-sale-item-row]')].map((row) => ({
        price: row.querySelector('[data-sale-product]')?.selectedOptions?.[0]?.dataset.price || '',
        quantity: row.querySelector('[data-sale-quantity]')?.value || '',
    })),
);
const centsToMoney = (cents) => (cents / 100n).toString() + '.' + (cents % 100n).toString().padStart(2, '0');
const updateSaleProductTotal = (form, updateAmount = false) => {
    const total = saleRowsTotalCents(form);
    const amount = form.elements.namedItem('amount');
    const totalLabel = form.querySelector('[data-sale-product-total]');
    const hint = form.querySelector('[data-sale-amount-hint]');
    const hasProducts = form.querySelector('[data-sale-item-row] [data-sale-product]:not([value=""])') &&
        [...form.querySelectorAll('[data-sale-item-row] [data-sale-product]')].some((select) => select.value);
    if (totalLabel) totalLabel.textContent = money(Number(centsToMoney(total)));
    if (amount && hasProducts) {
        amount.max = centsToMoney(total);
        if (updateAmount || amount.value === '') amount.value = centsToMoney(total);
        const enteredAmount = Number(amount.value);
        amount.setCustomValidity(
            amount.value !== '' && (!Number.isFinite(enteredAmount) || enteredAmount > Number(centsToMoney(total)))
                ? 'डिस्काउंट के बाद राशि उत्पादों के कुल मूल्य से अधिक नहीं हो सकती।'
                : '',
        );
        if (hint) hint.textContent = 'उत्पाद कुल ' + money(Number(centsToMoney(total))) + ' है। डिस्काउंट के बाद राशि इससे अधिक नहीं हो सकती।';
    } else if (amount) {
        amount.max = '999999999999.99';
        amount.setCustomValidity('');
        if (hint) hint.textContent = 'बिना उत्पाद चुने सामान्य बिक्री राशि दर्ज करें।';
    }
};
const addSaleItemRow = (form) => {
    const container = form.querySelector('[data-sale-items]');
    if (!container) return;
    const index = saleItemRowIndex++;
    const row = document.createElement('div');
    row.className = 'row g-2 align-items-end mb-2';
    row.dataset.saleItemRow = '';
    row.innerHTML = '<div class="col-12 col-md-6"><label class="form-label" for="sale-product-' + index + '">उत्पाद</label><select id="sale-product-' + index + '" class="form-select" name="items[' + index + '][product_id]" data-sale-product>' + saleProductOptions() + '</select></div>' +
        '<div class="col-8 col-md-3"><label class="form-label" for="sale-quantity-' + index + '">मात्रा</label><input id="sale-quantity-' + index + '" class="form-control" type="number" name="items[' + index + '][quantity]" min="0.001" step="0.001" inputmode="decimal" placeholder="0.000" data-sale-quantity></div>' +
        '<div class="col-4 col-md-3"><button type="button" class="btn btn-outline-danger w-100" data-sale-remove-item>हटाएँ</button></div>';
    container.append(row);
};
const addScannedProductToSale = async (barcode, saleForm = null) => {
    const form = saleForm || document.querySelector('#financial-drawer-form[data-idempotency]');
    if (!form || !form.querySelector('[data-sale-items]')) return;
    const feedback = form.querySelector('[data-scanner-sale-feedback]');
    const say = (message, kind = 'secondary') => {
        if (!feedback) return;
        feedback.className = 'small mb-2 text-' + kind;
        feedback.textContent = message;
    };
    try {
        await loadSaleProductCatalog();
        const payload = await request('/products/lookup?barcode=' + encodeURIComponent(barcode));
        const product = payload.data;
        const available = saleProductCatalog.find((item) => Number(item.id) === Number(product.id));
        if (!available) {
            say('बारकोड मिला, लेकिन उत्पाद सक्रिय बिक्री स्टॉक में उपलब्ध नहीं है: ' + (product.name || barcode), 'danger');
            return;
        }
        let row = [...form.querySelectorAll('[data-sale-item-row]')].find((item) =>
            Number(item.querySelector('[data-sale-product]')?.value) === Number(product.id)
        );
        if (!row) {
            form.querySelector('[data-sale-empty-note]')?.remove();
            addSaleItemRow(form);
            row = form.querySelector('[data-sale-item-row]:last-child');
            const select = row?.querySelector('[data-sale-product]');
            if (!select) throw new Error('बिक्री उत्पाद पंक्ति नहीं बन सकी।');
            select.value = String(product.id);
            select.dispatchEvent(new Event('change', { bubbles: true }));
            const quantity = row.querySelector('[data-sale-quantity]');
            quantity.value = '1';
        } else {
            const quantity = row.querySelector('[data-sale-quantity]');
            quantity.value = (Number(quantity.value || 0) + 1).toString();
        }
        updateSaleProductTotal(form, true);
        say('उत्पाद जोड़ा गया: ' + product.name + ' · मात्रा ' + row.querySelector('[data-sale-quantity]').value, 'success');
    } catch (error) {
        say(error.message || 'बारकोड से उत्पाद नहीं जोड़ा जा सका।', 'danger');
    }
};
if ('BroadcastChannel' in window) {
    const scannerChannel = new BroadcastChannel('kk-scanner');
    scannerChannel.addEventListener('message', (event) => {
        const barcode = event.data?.type === 'barcode' ? String(event.data.barcode || '').trim() : '';
        if (barcode) addScannedProductToSale(barcode);
    });
}

const addScannedProductToRevision = async (barcode, form) => {
    const feedback = form.querySelector('[data-scanner-sale-feedback]');
    const say = (message, kind = 'secondary') => {
        if (!feedback) return;
        feedback.className = 'small mb-2 text-' + kind;
        feedback.textContent = message;
    };
    try {
        await loadSaleProductCatalog();
        const payload = await request('/products/lookup?barcode=' + encodeURIComponent(barcode));
        const product = payload.data;
        const available = saleProductCatalog.find((item) => Number(item.id) === Number(product.id));
        if (!available) {
            say('बारकोड मिला, लेकिन उत्पाद सक्रिय बिक्री स्टॉक में उपलब्ध नहीं है: ' + (product.name || barcode), 'danger');
            return;
        }
        let row = [...form.querySelectorAll('[data-sale-item-row]')].find((item) =>
            Number(item.querySelector('[data-revision-product]')?.value || item.querySelector('input[name$="[product_id]"]')?.value) === Number(product.id)
        );
        if (row) {
            const quantity = row.querySelector('[data-revision-quantity]');
            if (quantity) quantity.value = (Number(quantity.value || 0) + 1).toString();
        } else {
            const container = form.querySelector('[data-revision-items]');
            const index = Number(form.dataset.revisionNextIndex || container.querySelectorAll('[data-sale-item-row]').length);
            form.dataset.revisionNextIndex = String(index + 1);
            row = document.createElement('div');
            row.className = 'row g-2 align-items-end mb-2';
            row.dataset.saleItemRow = '';
            row.innerHTML = '<div class="col-12 col-md-6"><label class="form-label">नया उत्पाद</label><select class="form-select" name="items[' + index + '][product_id]" required data-revision-product>' + saleProductOptions() + '</select></div>' +
                '<div class="col-6 col-md-3"><label class="form-label">मात्रा</label><input class="form-control" type="number" min="0.001" step="0.001" name="items[' + index + '][quantity]" value="1" required data-revision-quantity></div>' +
                '<div class="col-6 col-md-3"><button type="button" class="btn btn-outline-danger w-100" data-sale-remove-item>हटाएँ</button></div>';
            container.append(row);
            const select = row.querySelector('[data-revision-product]');
            select.value = String(product.id);
            if (select.value !== String(product.id)) throw new Error('यह उत्पाद संशोधन सूची में उपलब्ध नहीं है।');
        }
        say('उत्पाद जोड़ा गया: ' + (product.name || barcode), 'success');
    } catch (error) {
        say(error.message || 'बारकोड से उत्पाद नहीं जोड़ा जा सका।', 'danger');
    }
};

const initializeSaleCameraScanner = (form, onBarcode = (barcode) => addScannedProductToSale(barcode, form)) => {
    const startButton = form.querySelector('[data-sale-camera-start]');
    const stopButton = form.querySelector('[data-sale-camera-stop]');
    const panel = form.querySelector('[data-sale-camera-panel]');
    const video = form.querySelector('[data-sale-camera-video]');
    const hint = form.querySelector('[data-sale-camera-hint]');
    const feedback = form.querySelector('[data-scanner-sale-feedback]');
    if (!startButton || !panel || !video) return;

    const isMobile = navigator.userAgentData?.mobile === true
        || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
    let stream = null;
    let detector = null;
    let frame = null;
    let detecting = false;
    let active = false;

    const say = (message, kind = 'secondary') => {
        if (feedback) {
            feedback.className = 'small mb-2 text-' + kind;
            feedback.textContent = message;
        }
    };
    const stop = () => {
        active = false;
        if (frame) cancelAnimationFrame(frame);
        frame = null;
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
        panel.hidden = true;
        startButton.disabled = !isMobile;
        if (stopButton) stopButton.disabled = true;
    };
    const detect = async () => {
        if (!active || detecting || !detector || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) {
            if (active) frame = requestAnimationFrame(detect);
            return;
        }
        detecting = true;
        try {
            const results = await detector.detect(video);
            const result = results.find((item) => item.rawValue);
            if (result?.rawValue) {
                const barcode = String(result.rawValue).trim();
                stop();
                say('बारकोड मिल गया। उत्पाद जोड़ा जा रहा है…', 'success');
                await onBarcode(barcode);
                startButton.textContent = 'अगला सामान स्कैन करें';
                return;
            }
        } catch (error) {
            stop();
            say('बारकोड पढ़ने में समस्या हुई। दोबारा कोशिश करें या सामान चुनें।', 'danger');
        } finally {
            detecting = false;
        }
        if (active) frame = requestAnimationFrame(detect);
    };
    const start = async () => {
        if (!isMobile) return;
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            say('इस मोबाइल पर कैमरा उपलब्ध नहीं है। सामान चुनकर जोड़ें।', 'warning');
            return;
        }
        if (!('BarcodeDetector' in window) || typeof BarcodeDetector.getSupportedFormats !== 'function') {
            say('इस browser में camera barcode scan उपलब्ध नहीं है। सामान चुनकर जोड़ें।', 'warning');
            return;
        }
        startButton.disabled = true;
        try {
            const supported = await BarcodeDetector.getSupportedFormats();
            const formats = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'codabar']
                .filter((format) => supported.includes(format));
            if (!formats.length) throw new Error('समर्थित barcode format उपलब्ध नहीं है।');
            detector = new BarcodeDetector({ formats });
            stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            });
            video.srcObject = stream;
            await video.play();
            panel.hidden = false;
            active = true;
            if (stopButton) stopButton.disabled = false;
            say('कैमरा चालू है। सामान का barcode कैमरे के सामने रखें।', 'success');
            frame = requestAnimationFrame(detect);
        } catch (error) {
            stop();
            say(error.name === 'NotAllowedError'
                ? 'कैमरा अनुमति नहीं मिली। Browser में camera permission दें।'
                : 'कैमरा शुरू नहीं हो सका। सामान चुनकर जोड़ें।', 'warning');
        }
    };

    if (!isMobile) {
        startButton.disabled = true;
        startButton.title = 'कैमरा स्कैन केवल मोबाइल पर उपलब्ध है।';
        if (hint) hint.textContent = 'Laptop पर सामान खोजकर या सूची से चुनकर जोड़ें।';
    }
    startButton.addEventListener('click', start);
    stopButton?.addEventListener('click', () => {
        stop();
        say('स्कैन रोक दिया गया।', 'secondary');
    });
    form.addEventListener('submit', stop, { once: true });
    const observer = new MutationObserver(() => {
        if (!form.isConnected) {
            stop();
            observer.disconnect();
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });
};

const initializeSaleProductPicker = async (form) => {
    const container = form.querySelector('[data-sale-items]');
    if (!container) return;
    container.innerHTML = '<div class="text-secondary small">उत्पाद सूची लोड हो रही है…</div>';
    try {
        await loadSaleProductCatalog();
        container.innerHTML = '<div class="text-secondary small" data-sale-empty-note>' +
            (saleProductCatalog.length ? 'उत्पाद चुनने के लिए “उत्पाद जोड़ें” दबाएँ।' : 'अभी बिक्री योग्य स्टॉक वाला कोई सक्रिय उत्पाद उपलब्ध नहीं है।') + '</div>';
        updateSaleProductTotal(form);
    } catch (error) {
        container.innerHTML = '<div class="alert alert-warning mb-0" role="status">उत्पाद सूची लोड नहीं हो सकी। आप बिना उत्पाद चुने सामान्य बिक्री दर्ज कर सकते हैं।</div>';
        form.querySelector('[data-sale-add-item]')?.setAttribute('disabled', 'disabled');
    }
};

const reportQuery = () => {
    const params = new URLSearchParams(buildQuery());
    return params;
};
const summaryCard = (label, value, note = '') => '<div class="col"><div class="border rounded p-3 h-100"><div class="text-secondary small">' + esc(label) + '</div><div class="h2 mb-0 mt-1">' + esc(value) + '</div>' + (note ? '<div class="text-secondary small mt-1">' + esc(note) + '</div>' : '') + '</div></div>';
const renderSalesSummary = (summary) => {
    if (!summaryRoot) return;
    summaryRoot.innerHTML = '<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">' +
        summaryCard('कुल बिक्री', money(summary.gross_sales), (summary.sale_count || 0) + ' बिक्री') +
        summaryCard('जमा राशि', money(summary.collected_amount), 'बिक्री के विरुद्ध कुल जमा') +
        summaryCard('बाकी राशि', money(summary.remaining_amount), 'बिक्री की मूल राशि में से बाकी') +
        summaryCard('जमा पूर्ण / उधार', money(summary.paid_sales_amount) + ' / ' + money(summary.unpaid_sales_amount), 'आंशिक बिक्री: ' + money(summary.partially_paid_sales_amount)) +
        '</div><p class="text-secondary small mb-0 mt-2">यहाँ बाकी राशि बिक्री के मूलधन की है; लेट फीस इसमें शामिल नहीं है।</p>';
};
const renderPaymentsSummary = (summary) => {
    if (!summaryRoot) return;
    summaryRoot.innerHTML = '<div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3">' +
        summaryCard('कुल जमा प्राप्त', money(summary.gross_receipts), 'सामान्य और बदली गई जमा') +
        summaryCard('रीवर्सल', money(summary.reversals), (summary.reversal_count || 0) + ' जमा वापस') +
        summaryCard('शुद्ध जमा', money(summary.net_collection), 'कुल प्राप्त में से रीवर्सल घटाकर') +
        summaryCard('बदली गई जमा', (summary.replacement_count || 0) + ' जमा', money(summary.unverified_replacements)) +
        summaryCard('बिक्री के साथ स्वतः जमा', money(summary.auto_settlements), 'अलग से दर्ज बिक्री-जमा') +
        '</div>';
};
const renderSalesMobileCards = (sales = []) => {
    if (!sales.length) return;
    const cards = sales.map((sale) => {
        const customer = sale.customer?.name_hi || sale.customer?.name_original || 'ग्राहक उपलब्ध नहीं';
        const status = saleStatusLabel(sale.payment_status);
        const statusClass = sale.payment_status === 'PAID' ? 'success' : sale.payment_status === 'PARTIALLY_PAID' ? 'info' : 'warning';
        const actions = '<button type="button" class="btn btn-primary btn-sm" data-financial-action="view-sale" data-id="' + esc(sale.id) + '">विवरण देखें</button>' +
            (['owner', 'manager'].includes(config.role) ? '<button type="button" class="btn btn-outline-success btn-sm" data-customer-return-open="' + esc(sale.id) + '">वापसी</button>' : '') +
            (config.role === 'owner' ? '<button type="button" class="btn btn-outline-secondary btn-sm" data-financial-action="revise-sale" data-id="' + esc(sale.id) + '" data-description="' + esc(sale.description || '') + '">संशोधन</button>' : '');
        return '<article class="financial-sale-card">' +
            '<div class="financial-sale-card__top"><div><div class="financial-sale-card__number">बिक्री #' + esc(sale.sale_number) + '</div><div class="financial-sale-card__customer">' + esc(customer) + customerLifecycleLabel(sale.customer) + '</div></div><span class="badge bg-' + statusClass + '-lt">' + esc(status) + '</span></div>' +
            '<div class="financial-sale-card__amount"><span>बिक्री राशि</span><strong>' + money(sale.amount) + '</strong></div>' +
            '<div class="financial-sale-card__balances"><div><span>जमा</span><strong>' + money(sale.collected_amount) + '</strong></div><div><span>बाकी</span><strong>' + money(sale.remaining_amount) + '</strong></div></div>' +
            '<div class="financial-sale-card__date">' + date(sale.sale_date) + '</div><div class="financial-sale-card__actions">' + actions + '</div></article>';
    }).join('');
    root.insertAdjacentHTML('afterbegin', '<div class="financial-sales-mobile" aria-label="बिक्री सूची">' + (cards || '<div class="empty-state"><i class="ti ti-inbox" aria-hidden="true"></i><h3>कोई बिक्री नहीं मिली</h3><p>खोज या फ़िल्टर बदलकर देखें।</p></div>') + '</div>');
};
const loadSales = async (signal) => {
    const [payload, report] = await Promise.all([
        request('/sales?' + buildQuery(), { signal }),
        request('/registers/sales?' + reportQuery().toString(), { signal }),
    ]);
    renderSalesSummary(report.summary || {});
    renderTable(['बिक्री नंबर', 'ग्राहक', 'तारीख', 'बिक्री राशि', 'जमा राशि', 'बाकी राशि', 'स्थिति', 'कार्रवाई'], (payload.data || []).map((sale) => {
        return [
            '<button type="button" class="btn btn-link p-0 align-baseline fw-bold" data-financial-action="view-sale" data-id="' + esc(sale.id) + '" aria-label="बिक्री नंबर ' + esc(sale.sale_number) + ' का विवरण देखें">' + esc(sale.sale_number) + '</button>',
            esc(sale.customer?.name_hi || sale.customer?.name_original || '—') + customerLifecycleLabel(sale.customer),
            date(sale.sale_date), money(sale.amount), money(sale.collected_amount), money(sale.remaining_amount),
        '<span class="badge bg-' + (sale.payment_status === 'PAID' ? 'success' : 'warning') + '-lt">' + esc(saleStatusLabel(sale.payment_status)) + '</span>',
        '<div class="d-flex flex-wrap gap-1"><button class="btn btn-sm btn-outline-primary" type="button" data-financial-action="view-sale" data-id="' + esc(sale.id) + '"><i class="ti ti-eye me-1" aria-hidden="true"></i>विवरण</button>' +
            (['owner', 'manager'].includes(config.role) ? '<button class="btn btn-sm btn-outline-success" type="button" data-customer-return-open="' + esc(sale.id) + '"><i class="ti ti-arrow-back-up me-1" aria-hidden="true"></i>वापसी</button>' : '') +
            (config.role === 'owner' ? '<button class="btn btn-sm btn-outline-secondary" type="button" data-financial-action="revise-sale" data-id="' + esc(sale.id) + '" data-description="' + esc(sale.description || '') + '"><i class="ti ti-edit me-1" aria-hidden="true"></i>विवरण संशोधन</button>' : '') + '</div>',
    ]; 
    }));
    if (section === 'sales') renderSalesMobileCards(payload.data || []);
    renderPagination(payload.meta);
};
const renderPaymentsMobileCards = (payments = []) => {
    if (!payments.length) return;
    const cards = payments.map((payment) => {
        const customer = payment.customer?.name_hi || payment.customer?.name_original || 'ग्राहक उपलब्ध नहीं';
        const isReversed = Number(payment.revisions_count || 0) > 0;
        const status = isReversed ? 'रिवर्स किया गया' : payment.replacement_for_payment_id ? 'बदली गई जमा' : paymentTypeLabel(payment.payment_type);
        const statusClass = isReversed ? 'danger' : payment.replacement_for_payment_id ? 'info' : paymentTypeBadgeClass(payment.payment_type);
        const actions = '<button type="button" class="btn btn-primary btn-sm" data-financial-action="view-payment" data-id="' + esc(payment.id) + '">विवरण देखें</button>' +
            (config.role === 'owner' && payment.payment_type === 'NORMAL' && !isReversed
                ? '<button type="button" class="btn btn-outline-danger btn-sm" data-financial-action="correct-payment" data-id="' + esc(payment.id) + '" data-customer-id="' + esc(payment.customer_id) + '" data-payment-number="' + esc(payment.payment_number) + '" data-payment-amount="' + esc(payment.amount) + '" data-customer-name="' + esc(customer) + '">रिवर्स / बदलें</button>'
                : '');
        return '<article class="financial-payment-card">' +
            '<div class="financial-payment-card__top"><div><div class="financial-payment-card__number">जमा #' + esc(payment.payment_number) + '</div><div class="financial-payment-card__customer">' + esc(customer) + customerLifecycleLabel(payment.customer) + '</div></div><span class="badge bg-' + statusClass + '-lt">' + esc(status) + '</span></div>' +
            '<div class="financial-payment-card__amount"><span>जमा राशि</span><strong>' + money(payment.amount) + '</strong></div>' +
            '<div class="financial-payment-card__meta"><span><i class="ti ti-calendar me-1" aria-hidden="true"></i>' + date(payment.payment_date) + '</span><span><i class="ti ti-wallet me-1" aria-hidden="true"></i>' + esc(paymentMethodLabel(payment.payment_method)) + '</span></div>' +
            '<div class="financial-payment-card__actions">' + actions + '</div></article>';
    }).join('');
    root.insertAdjacentHTML('afterbegin', '<div class="financial-payments-mobile" aria-label="जमा सूची">' + cards + '</div>');
};
const loadPayments = async (signal) => {
    const [payload, report] = await Promise.all([
        request('/payments?' + buildQuery(), { signal }),
        request('/registers/payments?' + reportQuery().toString(), { signal }),
    ]);
    renderPaymentsSummary(report.summary || {});
    renderTable(['जमा नंबर', 'ग्राहक', 'तारीख', 'राशि', 'माध्यम', 'प्रकार', 'कार्रवाई'], (payload.data || []).map((payment) => {
        const isReversed = Number(payment.revisions_count || 0) > 0;
        const rowText = (value) => isReversed
            ? '<span class="text-muted text-decoration-line-through">' + value + '</span>'
            : value;

        return [
            rowText('<button type="button" class="btn btn-link p-0 align-baseline fw-bold" data-financial-action="view-payment" data-id="' + esc(payment.id) + '" aria-label="भुगतान नंबर ' + esc(payment.payment_number) + ' का विवरण देखें">' + esc(payment.payment_number) + '</button>'),
            rowText(esc(payment.customer?.name_hi || payment.customer?.name_original || '—') + customerLifecycleLabel(payment.customer)),
            rowText(date(payment.payment_date)),
            rowText(money(payment.amount)),
            rowText(esc(paymentMethodLabel(payment.payment_method))),
            rowText('<span class="badge bg-' + paymentTypeBadgeClass(payment.payment_type) + '-lt">' + esc(paymentTypeLabel(payment.payment_type)) + '</span>' +
                (payment.replacement_for_payment_id ? '<div class="small text-info">बदली गई जमा</div>' : '') +
                (isReversed ? '<div class="small text-danger">रीवर्सल दर्ज</div>' : '')),
            '<div class="d-flex flex-wrap gap-1"><button class="btn btn-sm btn-outline-primary" type="button" data-financial-action="view-payment" data-id="' + esc(payment.id) + '"><i class="ti ti-eye me-1" aria-hidden="true"></i>विवरण</button>' +
                (config.role === 'owner' && payment.payment_type === 'NORMAL' && !isReversed
                    ? '<button class="btn btn-sm btn-outline-danger" type="button" data-financial-action="correct-payment" data-id="' + esc(payment.id) + '" data-customer-id="' + esc(payment.customer_id) + '" data-payment-number="' + esc(payment.payment_number) + '" data-payment-amount="' + esc(payment.amount) + '" data-customer-name="' + esc(payment.customer?.name_hi || payment.customer?.name_original || 'ग्राहक') + '"><i class="ti ti-arrow-back-up me-1" aria-hidden="true"></i>रिवर्स / बदलें</button>'
                    : (isReversed ? '<span class="badge bg-danger-lt align-self-center">रिवर्स किया गया</span>' : '')) + '</div>',
        ];
    }));
    if (section === 'payments') renderPaymentsMobileCards(payload.data || []);
    renderPagination(payload.meta);
};

const renderCashMovementsSummary = (summary) => {
    if (!summaryRoot) return;
    summaryRoot.innerHTML = '<div class="row financial-cash-summary-grid">' +
        summaryCard('नकद आया', money(summary.cash_in), 'नकद में मिली रकम') +
        summaryCard('नकद गया', money(summary.cash_out), 'रिवर्सल और ग्राहक वापसी') +
        summaryCard('शुद्ध नकद बदलाव', money(summary.net_cash_movement), (summary.movement_count || 0) + ' प्रविष्टियाँ · नकद आया में से नकद गया घटाकर') +
        '</div><p class="text-secondary small mb-0 mt-2">उधारी की जमा या कटौती इसमें शामिल नहीं है।</p>';
};
const renderCashMovementsMobileCards = (movements = []) => {
    if (!movements.length) return;
    const cards = movements.map((movement) => {
        const isCashIn = movement.direction === 'CASH_IN';
        const direction = isCashIn ? 'नकद आया' : 'नकद गया';
        const source = movement.source_type === 'CUSTOMER_RETURN'
            ? 'ग्राहक को नकद वापसी'
            : movement.source_type === 'PAYMENT_REVERSAL' ? 'जमा रिवर्सल' : 'नकद जमा';
        const customer = movement.customer_name_hi || movement.customer_name || 'ग्राहक उपलब्ध नहीं';
        return '<article class="financial-cash-movement-card">' +
            '<div class="financial-cash-movement-card__top"><span class="badge bg-' + (isCashIn ? 'success' : 'danger') + '-lt">' + direction + '</span><time>' + date(movement.movement_date) + '</time></div>' +
            '<div class="financial-cash-movement-card__customer">' + esc(customer) + '</div>' +
            '<div class="financial-cash-movement-card__amount financial-cash-movement-card__amount--' + (isCashIn ? 'in' : 'out') + '"><span>' + source + '</span><strong>' + (isCashIn ? '+' : '−') + money(movement.amount) + '</strong></div>' +
            '<div class="financial-cash-movement-card__meta">' +
            '<span>नंबर: ' + esc(movement.reference_number || '—') + '</span>' +
            (movement.sale_number ? '<span>बिक्री: ' + esc(movement.sale_number) + '</span>' : '') +
            (movement.description ? '<p>' + esc(movement.description) + '</p>' : '') +
            '</div></article>';
    }).join('');
    root.insertAdjacentHTML('afterbegin', '<div class="financial-cash-movements-mobile" aria-label="नकद आवक-जावक सूची">' + cards + '</div>');
};
const loadCashMovements = async (signal) => {
    const payload = await request('/registers/cash-movements?' + reportQuery().toString(), { signal });
    renderCashMovementsSummary(payload.summary || {});
    renderTable(['तारीख', 'प्रकार', 'ग्राहक', 'राशि', 'संदर्भ', 'संबंधित बिक्री', 'विवरण'], (payload.data || []).map((movement) => [
        date(movement.movement_date),
        '<span class="badge bg-' + (movement.direction === 'CASH_IN' ? 'success' : 'danger') + '-lt">' + (movement.direction === 'CASH_IN' ? 'नकद आया' : 'नकद गया') + '</span>' +
            '<div class="text-secondary small">' + (movement.source_type === 'CUSTOMER_RETURN' ? 'ग्राहक वापसी' : movement.source_type === 'PAYMENT_REVERSAL' ? 'जमा रिवर्सल' : 'नकद जमा') + '</div>',
        esc(movement.customer_name_hi || movement.customer_name || '—'),
        '<strong class="' + (movement.direction === 'CASH_IN' ? 'text-success' : 'text-danger') + '">' + (movement.direction === 'CASH_IN' ? '+' : '−') + money(movement.amount) + '</strong>',
        esc(movement.reference_number || '—'),
        esc(movement.sale_number || '—'),
        esc(movement.description || '—'),
    ]), 'इस अवधि में नकद आवक-जावक नहीं मिली', 'दूसरी तारीख की अवधि चुनें या खोज और फ़िल्टर बदलकर देखें।');
    renderCashMovementsMobileCards(payload.data || []);
    renderPagination(payload.meta);
};
const loadLedger = async (signal) => {
    const id = document.getElementById('financial-customer')?.value;
    if (!id) { root.innerHTML = '<div class="empty-state"><i class="ti ti-user-search"></i><h3>ग्राहक चुनें</h3><p>उस ग्राहक की खाता-बही देखने के लिए ऊपर से चयन करें।</p></div>'; return; }
    const payload = await request('/customers/' + id + '/ledger?' + buildQuery(), { signal });
    const displayEntries = ledgerDisplayRows(payload.data || []);
    let feeRowIndex = 0;
    const mobileCards = [];
    const rows = displayEntries.flatMap((entry) => {
        const groupedBreakdown = entry.entry_kind === 'INTEREST'
            ? groupSaleBreakdown(entry.sale_breakdown || [])
            : [];
        const feeDetailsId = 'ledger-fee-details-' + (++feeRowIndex);
        const hasFeeDetails = entry.entry_kind === 'INTEREST' && groupedBreakdown.length > 0;
        const saleId = entry.sale_id || (Array.isArray(entry.sale_ids) && entry.sale_ids.length === 1 ? entry.sale_ids[0] : null);
        const transactionLabel = entry.display_label === 'नगद बिक्री' && saleId
            ? '<button type="button" class="btn btn-link p-0 align-baseline" data-financial-action="view-sale" data-id="' + esc(saleId) + '">' +
                esc(entry.display_label) + (entry.sale_number ? ' ' + esc(entry.sale_number) : '') + '</button>'
            : entry.payment_number && entry.payment_id
                ? '<button type="button" class="btn btn-link p-0 align-baseline" data-financial-action="view-payment" data-id="' + esc(entry.payment_id) + '">' +
                    (entry.payment_type === 'REVERSAL' ? 'भुगतान रिवर्सल' : 'भुगतान') + ' · ' + esc(entry.payment_number) + '</button>'
                : entry.entry_kind === 'SALE' && saleId
                    ? '<button type="button" class="btn btn-link p-0 align-baseline" data-financial-action="view-sale" data-id="' + esc(saleId) + '">उधार बिक्री' + (entry.sale_number ? ' ' + esc(entry.sale_number) : '') + '</button>'
                    : entry.display_label
                        ? esc(entry.display_label)
                        : entry.entry_kind === 'INTEREST'
                        ? (hasFeeDetails
                            ? '<button type="button" class="btn btn-link p-0 align-baseline" data-ledger-fee-toggle="' + feeDetailsId + '" aria-expanded="false" aria-controls="' + feeDetailsId + '">लेट फीस (' + groupedBreakdown.length + ' बिक्री) <span class="ti ti-chevron-down ms-1" aria-hidden="true"></span></button>'
                            : 'लेट फीस (0 बिक्री)')
                        : esc(entryKindLabel(entry.entry_kind));
        const componentLabel = esc(financialComponentLabel(entry.component));
        const row = [
            date(entry.effective_date), transactionLabel, componentLabel,
            money(entry.debit), money(entry.credit), money(entry.total_balance),
        ];
        const detailRows = groupedBreakdown.map((item, index) =>
            '<tr><td>' + (index + 1) + '</td><td>' + date(item.interval_start_date) +
            ' – ' + date(item.interval_end_date_exclusive) + '</td><td>' + esc(item.actual_days) +
            '</td><td>' + money(item.eligible_principal_basis) + '</td><td>' +
            money(item.posted_interest) + '</td></tr>'
        ).join('');
        const detailTable = hasFeeDetails
            ? '<tr id="' + feeDetailsId + '" data-ledger-fee-details="' + feeDetailsId + '" hidden><td colspan="6">' +
                '<section class="py-2"><strong>' + esc(date(entry.effective_date)) +
                ' की लेट फीस का विवरण</strong><div class="kk-data-table-wrap mt-2"><table class="table table-sm financial-table mb-0">' +
                '<thead><tr><th>क्रमांक</th><th>अवधि</th><th>दिन</th><th>योग्य मूलधन</th><th>लेट फीस</th></tr></thead>' +
                '<tbody>' + detailRows + '</tbody></table></div></section></td></tr>'
            : '';
        const mainRow = hasFeeDetails ? { cells: row, after: detailTable } : row;
        const mobileFeeDetailsId = feeDetailsId + '-mobile';
        const mobileTransactionLabel = hasFeeDetails
            ? transactionLabel.replaceAll(feeDetailsId, mobileFeeDetailsId)
            : transactionLabel;
        const mobileFeeDetails = hasFeeDetails
            ? '<div id="' + mobileFeeDetailsId + '" data-ledger-fee-details="' + mobileFeeDetailsId + '" class="financial-ledger-card__fee-details" hidden>' +
                '<strong>' + esc(date(entry.effective_date)) + ' की लेट फीस का विवरण</strong>' +
                '<div class="financial-ledger-card__fee-list">' + groupedBreakdown.map((item) =>
                    '<div><span>' + date(item.interval_start_date) + ' – ' + date(item.interval_end_date_exclusive) +
                    ' · ' + esc(item.actual_days) + ' दिन</span><strong>' + money(item.posted_interest) + '</strong>' +
                    '<small>योग्य मूलधन: ' + money(item.eligible_principal_basis) + '</small></div>'
                ).join('') + '</div></div>'
            : '';
        mobileCards.push(
            '<article class="financial-ledger-card">' +
                '<div class="financial-ledger-card__top"><span>' + row[0] + '</span><span>' + componentLabel + '</span></div>' +
                '<div class="financial-ledger-card__label">' + mobileTransactionLabel + '</div>' +
                '<div class="financial-ledger-card__amounts"><div><span>बकाया बढ़ा</span><strong>' + row[3] +
                '</strong></div><div><span>जमा मिली</span><strong>' + row[4] + '</strong></div></div>' +
                '<div class="financial-ledger-card__balance"><span>बाकी</span><strong>' + row[5] + '</strong></div>' +
                mobileFeeDetails + '</article>'
        );
        return [mainRow];
    });
    renderTable(['तारीख', 'लेन-देन', 'खाते का भाग', 'बकाया बढ़ा', 'जमा मिली', 'बाकी'], rows);
    if (mobileCards.length) {
        root.insertAdjacentHTML('afterbegin', '<div class="financial-ledger-mobile" aria-label="ग्राहक खाता-बही">' + mobileCards.join('') + '</div>');
    }
    const current = payload.meta?.current_balance;
    if (current) {
        root.insertAdjacentHTML('afterbegin', '<section class="alert alert-primary mx-3 mt-3 mb-0" aria-label="वर्तमान बकाया">' +
            '<div class="small text-secondary">आज तक कुल बकाया</div>' +
            '<div class="h2 mb-2">' + money(current.total) + '</div>' +
            '<div class="d-flex flex-wrap gap-3 small"><span>मूलधन: <strong>' + money(current.principal) + '</strong></span>' +
            '<span>लेट फीस: <strong>' + money(current.interest) + '</strong></span></div></section>');
    }
    const opening = payload.meta?.opening_balance;
    if (opening) {
        root.insertAdjacentHTML('afterbegin', '<div class="alert alert-info mx-3 mt-3 mb-0" role="status">चुनी अवधि की शुरुआत में बकाया — मूलधन: <strong>' +
            money(opening.principal) + '</strong> · लेट फीस: <strong>' + money(opening.interest) + '</strong> · कुल: <strong>' + money(opening.total) + '</strong></div>');
    }
    renderPagination(payload.meta);
};
const printCustomerLedger = async () => {
    const customerId = document.getElementById('financial-customer')?.value;
    if (!customerId) {
        showMessage('प्रिंट करने से पहले ग्राहक चुनें।', 'error');
        return;
    }

    // Open the print tab synchronously from the user click to avoid popup blockers.
    const printWindow = window.open('', '_blank');
    if (!printWindow) {
        showMessage('ब्राउज़र ने print window रोक दी। कृपया इस साइट के pop-ups की अनुमति दें।', 'error');
        return;
    }

    const button = document.getElementById('financial-ledger-print');
    if (button) button.disabled = true;

    try {
        const from = document.getElementById('financial-from')?.value || '';
        const to = document.getElementById('financial-to')?.value || '';
        const { rows, meta, pages } = await fetchAllLedgerPages(request, customerId, { from, to, perPage: 100 });
        const customer = customers.find((item) => String(item.id) === String(customerId)) || {};
        const customerName = customer.name_hi || customer.name_original || customer.name_en || 'ग्राहक';
        const opening = meta.opening_balance || { principal: '0.00', interest: '0.00', total: '0.00' };
        const closing = rows.length
            ? {
                principal: rows[rows.length - 1].principal_balance,
                interest: rows[rows.length - 1].interest_balance,
                total: rows[rows.length - 1].total_balance,
            }
            : opening;
        const cents = (value) => {
            const [whole, fraction = ''] = String(value || '0').split('.');
            return (BigInt(whole || '0') * 100n) + BigInt((fraction + '00').slice(0, 2));
        };
        const displayRows = ledgerDisplayRows(rows);
        const totalDebit = displayRows.reduce((sum, row) => sum + cents(row.debit), 0n);
        const totalCredit = displayRows.reduce((sum, row) => sum + cents(row.credit), 0n);
        const moneyFromCents = (value) => money(Number(value) / 100);
        const transactionLabel = (entry) => {
            if (entry.payment_number) {
                const reversal = entry.entry_kind === 'PAYMENT_REVERSAL'
                    || entry.entry_kind === 'REVERSAL'
                    || entry.payment_type === 'REVERSAL';
                return (reversal ? 'भुगतान रिवर्सल' : 'भुगतान') + ' · ' + entry.payment_number;
            }
            if (entry.entry_kind === 'SALE' && entry.sale_number) {
                return 'उधार बिक्री ' + entry.sale_number;
            }
            if (entry.entry_kind === 'INTEREST') {
                return 'लेट फीस (' + groupSaleBreakdown(entry.sale_breakdown || []).length + ' बिक्री)';
            }
            return entryKindLabel(entry.entry_kind);
        };
        const componentLabel = (entry) => financialComponentLabel(entry.component);
        const tableRows = ledgerDisplayRows(rows).map((entry) => {
            const breakdownRows = (entry.entry_kind === 'INTEREST' ? groupSaleBreakdown(entry.sale_breakdown || []) : []).map((item, index) =>
                '<tr><td>' + (index + 1) + '</td><td>' + esc(date(item.interval_start_date)) +
                ' – ' + esc(date(item.interval_end_date_exclusive)) + '</td><td class="number">' +
                esc(item.actual_days) + '</td><td class="number">' + esc(money(item.eligible_principal_basis)) +
                '</td><td class="number">' + esc(money(item.posted_interest)) + '</td></tr>'
            ).join('');
            const breakdown = breakdownRows
                ? '<tr><td colspan="8"><strong>' + esc(date(entry.effective_date)) + ' की लेट फीस का विवरण</strong><br><strong>बिक्री-वार लेट फीस विवरण</strong><table><thead><tr><th>क्रमांक</th><th>अवधि</th><th>दिन</th><th>योग्य मूलधन</th><th>लेट फीस</th></tr></thead><tbody>' + breakdownRows + '</tbody></table></td></tr>'
                : '';
            return '<tr>' +
                '<td>' + esc(date(entry.effective_date)) + '</td>' +
                '<td>' + esc(entry.display_label || transactionLabel(entry)) + '</td>' +
                '<td>' + esc(componentLabel(entry)) + '</td>' +
                '<td class="number">' + esc(money(entry.debit)) + '</td>' +
                '<td class="number">' + esc(money(entry.credit)) + '</td>' +
                '<td class="number">' + esc(money(entry.principal_balance)) + '</td>' +
                '<td class="number">' + esc(money(entry.interest_balance)) + '</td>' +
                '<td class="number">' + esc(money(entry.total_balance)) + '</td>' +
                '</tr>';
        }).join('');
        const rangeLabel = from || to
            ? (from ? date(from) : 'शुरुआत से') + ' — ' + (to ? date(to) : 'आज तक')
            : 'सभी लेन-देन';
        const html = '<!doctype html><html lang="hi"><head><meta charset="utf-8">' +
            '<meta name="viewport" content="width=device-width, initial-scale=1">' +
            '<title>' + esc(customerName) + ' — ग्राहक खाता-बही</title>' +
            '<style>' +
            '@page{size:A4 landscape;margin:12mm}' +
            '*{box-sizing:border-box}body{font-family:Arial,"Noto Sans Devanagari",sans-serif;color:#172033;margin:0;font-size:11px}' +
            'h1{font-size:22px;margin:0 0 5px}h2{font-size:13px;margin:0 0 8px}.muted{color:#64748b}' +
            '.header{display:flex;justify-content:space-between;gap:20px;border-bottom:2px solid #166534;padding-bottom:12px;margin-bottom:14px}' +
            '.meta{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0 16px}' +
            '.meta div,.balance{border:1px solid #dbe3ec;border-radius:6px;padding:8px}.meta strong,.balance strong{display:block;margin-top:3px;font-size:12px}' +
            '.balances{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:16px}' +
            'table{width:100%;border-collapse:collapse;font-size:10px}thead{display:table-header-group}th,td{border:1px solid #cbd5e1;padding:6px 5px;text-align:left}th{background:#f1f5f9;font-weight:700}.number{text-align:right;white-space:nowrap}tfoot{font-weight:700;background:#f8fafc}' +
            '.footer{display:flex;justify-content:space-between;margin-top:14px;color:#64748b;font-size:9px}' +
            '@media print{.no-print{display:none!important}tr{break-inside:avoid}body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}' +
            '</style></head><body>' +
            '<header class="header"><div><div class="muted">' + esc(config.shopName || 'Kisan Khata') + '</div><h1>ग्राहक खाता-बही</h1><div>' + esc(customerName) + '</div></div>' +
            '<div class="muted">प्रिंट दिनांक: ' + esc(new Date().toLocaleString('en-IN')) + '</div></header>' +
            '<section class="meta"><div>ग्राहक<strong>' + esc(customerName) + '</strong></div><div>अवधि<strong>' + esc(rangeLabel) + '</strong></div><div>कुल लेन-देन<strong>' + rows.length + '</strong></div></section>' +
            '<section class="balances"><div class="balance">अवधि की शुरुआत में मूलधन<strong>' + esc(money(opening.principal)) + '</strong></div><div class="balance">अवधि की शुरुआत में लेट फीस<strong>' + esc(money(opening.interest)) + '</strong></div><div class="balance">अवधि की शुरुआत में कुल<strong>' + esc(money(opening.total)) + '</strong></div></section>' +
            '<table><thead><tr><th>तारीख</th><th>लेन-देन</th><th>खाता</th><th class="number">बकाया बढ़ा</th><th class="number">जमा मिली</th><th class="number">मूलधन बाकी</th><th class="number">लेट फीस बाकी</th><th class="number">कुल बाकी</th></tr></thead>' +
            '<tbody>' + (tableRows || '<tr><td colspan="8" style="text-align:center;padding:18px">इस अवधि में कोई लेन-देन नहीं है।</td></tr>') + '</tbody>' +
            '<tfoot><tr><td colspan="3">कुल</td><td class="number">' + esc(moneyFromCents(totalDebit)) + '</td><td class="number">' + esc(moneyFromCents(totalCredit)) + '</td><td colspan="3">अवधि के अंत का शेष: ' + esc(money(closing.total)) + '</td></tr></tfoot></table>' +
            '<section class="balances" style="margin-top:14px"><div class="balance">अवधि के अंत में मूलधन<strong>' + esc(money(closing.principal)) + '</strong></div><div class="balance">अवधि के अंत में लेट फीस<strong>' + esc(money(closing.interest)) + '</strong></div><div class="balance">अवधि के अंत में कुल<strong>' + esc(money(closing.total)) + '</strong></div></section>' +
            '<div class="footer"><span>यह विवरण Kisan Khata के ग्राहक खाता-बही से तैयार किया गया है।</span><span>पृष्ठ डेटा: ' + rows.length + ' रिकॉर्ड · ' + pages + ' पेज लोड</span></div>' +
            '</body></html>';

        printWindow.document.open();
        printWindow.document.write(html);
        printWindow.document.close();
        window.setTimeout(() => {
            printWindow.focus();
            printWindow.print();
        }, 300);
    } catch (error) {
        printWindow.document.open();
        printWindow.document.write('<!doctype html><html><body><p>खाता-बही प्रिंट नहीं हो सकी: ' + esc(error.message) + '</p></body></html>');
        printWindow.document.close();
        showMessage('खाता-बही तैयार नहीं हो सकी: ' + error.message, 'error');
    } finally {
        if (button) button.disabled = false;
    }
};

const loadInterest = async (signal) => {
    const payload = await request('/interest-policy', { signal });
    const versions = payload.data || [];
    currentShopPolicy = versions[0] || null;
    const overrideButton = document.getElementById('open-customer-policy-drawer');
    if (overrideButton) {
        overrideButton.disabled = versions.length === 0;
        overrideButton.title = versions.length === 0 ? 'पहले दुकान की लेट फीस नीति configure करें।' : '';
    }
    if (versions.length === 0) {
        root.innerHTML = '<div class="empty-state"><i class="ti ti-percentage" aria-hidden="true"></i><h3>दुकान की लेट फीस नीति अभी निर्धारित नहीं है</h3><p>इस पुरानी दुकान के लिए पहले “नई दुकान की लेट फीस नीति” से पहली नीति बनाएँ। कोई लेट फीस दर अपने-आप लागू नहीं की जाएगी।</p></div>';
        return;
    }
    const policyCards = versions.map((version) => '<article class="interest-policy-card"><div class="interest-policy-card__top"><div><span>नीति संस्करण</span><strong>#' + esc(version.version_number) + '</strong></div><div><span>लागू होने की तारीख</span><strong>' + date(version.effective_from) + '</strong></div></div><div class="interest-policy-card__rate"><span>मासिक लेट फीस दर</span><strong>' + esc(version.monthly_rate_percent) + '%</strong></div><dl class="interest-policy-card__facts"><div><dt>बिना लेट फीस के दिन</dt><dd>' + esc(version.grace_days) + ' दिन</dd></div><div><dt>लेट फीस मूलधन में जोड़ना</dt><dd>' + (version.capitalization_enabled ? 'चालू' : 'बंद') + '</dd></div><div><dt>जमा राशि का क्रम</dt><dd>' + esc(waterfallLabel(version.payment_waterfall)) + '</dd></div><div><dt>सालाना हिसाब की तारीखें</dt><dd>' + esc(version.annual_settlement_month_1 + '/' + version.annual_settlement_day_1 + ' · ' + version.annual_settlement_month_2 + '/' + version.annual_settlement_day_2) + '</dd></div></dl></article>').join('');
    const policyRows = versions.map((version) => '<tr><td>' + esc(version.version_number) + '</td><td>' + date(version.effective_from) + '</td><td>' + esc(version.monthly_rate_percent) + '%</td><td>' + esc(version.grace_days) + ' दिन</td><td>' + (version.capitalization_enabled ? 'चालू' : 'बंद') + '</td><td>' + esc(waterfallLabel(version.payment_waterfall)) + '</td><td>' + esc(version.annual_settlement_month_1 + '/' + version.annual_settlement_day_1 + ' · ' + version.annual_settlement_month_2 + '/' + version.annual_settlement_day_2) + '</td></tr>').join('');
    root.innerHTML = '<div class="interest-policy-cards">' + policyCards + '</div><div class="interest-policy-desktop kk-data-table-wrap"><table class="table table-vcenter financial-table"><thead><tr><th>संस्करण</th><th>लागू तारीख</th><th>मासिक दर</th><th>छूट अवधि</th><th>मूलधन में जोड़ना</th><th>जमा समायोजन क्रम</th><th>वार्षिक हिसाब की तारीखें</th></tr></thead><tbody>' + policyRows + '</tbody></table></div>';
};
const loadInterestHistory = async (signal) => {
    const target = section === 'interest-history' ? root : document.getElementById('interest-history-results');
    const customerId = document.getElementById('interest-history-customer')?.value;
    if (!target) return;
    if (!customerId) {
        target.innerHTML = '<div class="financial-history-prompt"><i class="ti ti-user-search" aria-hidden="true"></i><h3>पहले ग्राहक चुनें</h3><p>ऊपर ग्राहक का नाम लिखें। फिर उस ग्राहक पर पहले लगी लेट फीस का हिसाब यहाँ दिखेगा।</p></div>';
        return;
    }
    const params = new URLSearchParams({ page: String(interestHistoryPage), per_page: String(interestHistoryPageSize) });
    const from = document.getElementById('financial-from')?.value;
    const to = document.getElementById('financial-to')?.value;
    if (from) params.set('from', from);
    if (to) params.set('to', to);
    try {
        const payload = await request('/customers/' + encodeURIComponent(customerId) + '/interest-history?' + params.toString(), { signal });
        const rows = payload.data || [];
        const meta = payload.meta || {};
        const total = Number(meta.total || 0), page = Number(meta.current_page || 1);
        const perPage = Number(meta.per_page || interestHistoryPageSize), lastPage = Math.max(1, Number(meta.last_page || 1));
        interestHistoryPageSize = perPage;
        const firstRecord = total ? ((page - 1) * perPage) + 1 : 0, lastRecord = total ? Math.min(page * perPage, total) : 0;
        const cause = (run) => run.trigger_type === 'CUSTOMER_PAYMENT'
            ? '<div class="financial-history-cause"><strong>जमा मिलने पर</strong>' + renderInterestPayment(run.payment) + '</div>'
            : '<div class="financial-history-cause"><strong>तय तारीख पर सालाना हिसाब</strong><span class="text-secondary small">सालाना हिसाब की तय तारीख पर जाँच हुई।</span></div>';
        const status = (run) => '<span class="badge bg-' + (run.status === 'COMPLETED' ? 'success' : run.status === 'FAILED' ? 'danger' : 'warning') + '-lt">' + esc(run.status === 'COMPLETED' ? 'हिसाब पूरा' : policyStatusLabel(run.status)) + '</span>';
        const cards = rows.map((run) => '<article class="financial-history-card"><div class="financial-history-card__top"><div><span class="text-secondary small">हिसाब की तारीख</span><strong>' + date(run.cutoff_date_exclusive) + '</strong><span class="text-secondary small">इस तारीख को शामिल नहीं किया गया है।</span></div>' + status(run) + '</div><div class="financial-history-card__amount"><span>कुल लगी लेट फीस</span><strong>' + money(run.posted_interest_total) + '</strong></div><div class="financial-history-card__facts"><div><span>जाँची गई बिक्री</span><strong>' + esc(run.items_count) + '</strong></div><div><span>लेट फीस लगी</span><strong>' + esc(run.charged_items_count ?? 0) + '</strong></div></div>' + cause(run) + '<button type="button" class="btn btn-outline-primary w-100 financial-history-card__detail" data-interest-run="' + esc(run.id) + '">यह हिसाब कैसे बना? पूरा विवरण देखें</button></article>').join('');
        const table = rows.map((run) => '<tr><td><strong>#' + esc(run.id) + '</strong><div class="text-secondary small">' + date(run.cutoff_date_exclusive) + '</div><div class="text-secondary small">अंतिम तारीख शामिल नहीं</div></td><td>' + (run.trigger_type === 'CUSTOMER_PAYMENT' ? '<div>जमा मिलने पर</div>' + renderInterestPayment(run.payment) : 'तय तारीख पर सालाना हिसाब') + '</td><td>' + status(run) + '</td><td><strong>' + esc(run.items_count) + '</strong> बिक्री जाँची<div class="text-secondary small">' + esc(run.charged_items_count ?? 0) + ' बिक्री पर लेट फीस लगी</div></td><td class="text-end"><strong>' + money(run.posted_interest_total) + '</strong></td><td><button type="button" class="btn btn-sm btn-outline-primary" data-interest-run="' + esc(run.id) + '">पूरा हिसाब देखें</button></td></tr>').join('');
        target.innerHTML = (rows.length ? '<div class="financial-history-mobile">' + cards + '</div><div class="financial-history-desktop kk-data-table-wrap"><table class="table table-vcenter financial-table"><thead><tr><th>गणना और तारीख</th><th>किस कारण</th><th>स्थिति</th><th>बिक्री का हिसाब</th><th class="text-end">कुल लगी लेट फीस</th><th>विवरण</th></tr></thead><tbody>' + table + '</tbody></table></div>' : '<div class="empty-state"><h3>इस अवधि में कोई हिसाब नहीं मिला</h3><p>इस ग्राहक पर चुनी गई तारीखों में लेट फीस की गणना दर्ज नहीं है। दूसरी अवधि चुनकर देख सकते हैं।</p></div>') +
            (total ? '<div class="financial-history-pagination"><span class="text-secondary small" aria-live="polite">' + firstRecord + ' से ' + lastRecord + ' तक · कुल ' + total + ' हिसाब</span><div class="d-flex align-items-center gap-2"><button type="button" class="btn btn-outline-secondary" data-interest-page="' + Math.max(1, page - 1) + '"' + (page <= 1 ? ' disabled' : '') + '>पिछले हिसाब</button><span class="small text-secondary"> ' + page + ' / ' + lastPage + ' </span><button type="button" class="btn btn-outline-secondary" data-interest-page="' + Math.min(lastPage, page + 1) + '"' + (page >= lastPage ? ' disabled' : '') + '>अगले हिसाब</button></div><label class="financial-history-page-size"><span class="small text-secondary">एक बार में</span><select class="form-select form-select-sm" data-interest-page-size aria-label="एक बार में कितने हिसाब दिखाएँ"><option value="10"' + (perPage === 10 ? ' selected' : '') + '>10</option><option value="20"' + (perPage === 20 ? ' selected' : '') + '>20</option><option value="50"' + (perPage === 50 ? ' selected' : '') + '>50</option><option value="100"' + (perPage === 100 ? ' selected' : '') + '>100</option></select></label></div>' : '') + '';
    } catch (error) {
        if (error.name !== 'AbortError') target.innerHTML = '<div class="alert alert-danger" role="alert">' + esc(error.message || 'लेट फीस का इतिहास लोड नहीं हो सका।') + '</div>';
    }
};
const loadInterestRunDetail = async (runId) => {
    const target = document.getElementById('interest-run-detail');
    const customerId = document.getElementById('interest-history-customer')?.value;
    const drawerRoot = target?.closest('.kk-drawer-root');
    if (!target || !customerId || !drawerRoot) return;

    target.innerHTML = '<div class="text-secondary py-4 text-center" role="status"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>पूरा हिसाब लोड हो रहा है…</div>';
    drawerRoot.dispatchEvent(new CustomEvent('kk-drawer:open', {
        bubbles: true,
        detail: { title: 'लेट फीस का पूरा हिसाब', width: 'wide' },
    }));

    try {
        const payload = await request('/customers/' + encodeURIComponent(customerId) + '/interest-history/' + encodeURIComponent(runId));
        const run = payload.data || {}, items = run.items || [];
        const chargedCount = items.filter((item) => Number(item.posted_interest) > 0).length;
        const detailCards = items.map((item) => '<article class="financial-history-item"><div class="financial-history-item__top"><div><strong>बिक्री क्रमांक ' + esc(item.sale?.number || item.sale?.id || '—') + '</strong><span class="text-secondary small">' + date(item.sale?.date) + '</span></div><strong>' + money(item.posted_interest) + '</strong></div><div class="financial-history-item__facts"><div><span>हिसाब की अवधि</span><strong>' + date(item.interval_start_date) + ' से ' + date(item.interval_end_date_exclusive) + '</strong><small>आखिरी तारीख शामिल नहीं</small></div><div><span>जिस बकाया पर हिसाब हुआ</span><strong>' + money(item.eligible_principal_basis) + '</strong></div><div><span>हिसाब के दिन</span><strong>' + esc(item.actual_days) + ' दिन</strong></div><div><span>छूट के दिन</span><strong>' + esc(item.grace_days_applied) + ' दिन</strong></div><div><span>मासिक दर</span><strong>' + esc(Number(item.monthly_rate_percent || 0).toString()) + '%</strong></div><div><span>गणना की रकम</span><strong>' + money(item.unrounded_interest) + '</strong></div></div><details class="financial-history-policy"><summary>नीति और खाता-बही का विवरण</summary><div class="small text-secondary mt-2">दुकान नीति संस्करण ' + esc(item.shop_policy?.version ?? '—') + ' · ग्राहक की विशेष दर का संस्करण ' + esc(item.customer_policy?.version ?? '—') + ' · जमा समायोजन क्रम: ' + esc(waterfallLabel(item.shop_policy?.payment_waterfall)) + '</div><div class="small mt-2">खाता-बही में दर्ज: ' + (item.ledger_entry ? '#' + esc(item.ledger_entry.id) + ' · ' + esc(financialComponentLabel(item.ledger_entry.component)) + ' · डेबिट ' + money(item.ledger_entry.debit) + ' · क्रेडिट ' + money(item.ledger_entry.credit) : 'इस बिक्री के लिए इस गणना से जुड़ी कोई खाता-बही प्रविष्टि नहीं') + '</div><div class="small text-secondary mt-1">मूलधन में जोड़ने की नीति: ' + (item.capitalization_enabled ? 'नीति में अनुमति थी' : 'नीति में अनुमति नहीं थी') + '</div></details></article>').join('');
        target.innerHTML = '<section class="financial-history-detail"><div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><div><h3 class="h4 mb-1">लेट फीस का पूरा हिसाब</h3><p class="text-secondary small mb-1">' + esc(run.trigger_type === 'CUSTOMER_PAYMENT' ? 'जमा मिलने पर' : 'तय तारीख पर सालाना हिसाब') + ' · हिसाब की तारीख: ' + date(run.cutoff_date_exclusive) + ' (यह तारीख शामिल नहीं है)</p><p class="text-secondary small mb-0">' + items.length + ' बिक्री जाँची गईं · ' + chargedCount + ' पर लेट फीस लगी</p></div><span class="badge bg-' + (run.status === 'COMPLETED' ? 'success' : run.status === 'FAILED' ? 'danger' : 'warning') + '-lt">' + esc(run.status === 'COMPLETED' ? 'हिसाब पूरा' : policyStatusLabel(run.status)) + '</span></div>' + (run.trigger_type === 'CUSTOMER_PAYMENT' ? '<section class="border rounded p-3 mb-3"><h4 class="h5 mb-2">जिस जमा पर यह हिसाब शुरू हुआ</h4>' + renderInterestPayment(run.payment) + '</section>' : '') + '<p class="small text-secondary mb-3">₹0.00 वाली बिक्री पर उस अवधि में लेट फीस नहीं लगी।</p>' + (items.length ? '<div class="financial-history-drawer-items">' + detailCards + '</div>' : '<p class="text-secondary mb-0">इस गणना में कोई बिक्री शामिल नहीं थी।</p>') + '</section>';
    } catch (error) {
        target.innerHTML = '<div class="alert alert-danger mb-0" role="alert">' + esc(error.message || 'गणना का विवरण लोड नहीं हो सका।') + '</div>';
    }
};
let reconciliationReport = null;
const reconciliationTypeLabels = {
    missing_account_projection: 'ग्राहक का खाता-शेष रिकॉर्ड नहीं मिला',
    account_projection_mismatch: 'खाते के मौजूदा शेष में अंतर',
    last_financial_event_mismatch: 'आखिरी वित्तीय लेन-देन की तारीख अलग',
    interest_checkpoint_mismatch: 'लेट फीस हिसाब की आखिरी तारीख अलग',
    sale_payment_status_mismatch: 'बिक्री की जमा स्थिति अलग',
    missing_balance_snapshot: 'इस तारीख का पुराना शेष रिकॉर्ड नहीं मिला',
    balance_snapshot_mismatch: 'पुराने शेष में अंतर',
    balance_snapshot_source_mismatch: 'पुराने शेष का स्रोत रिकॉर्ड अलग',
    payment_allocation_missing: 'जमा का बँटवारा रिकॉर्ड नहीं मिला',
    allocation_header_mismatch: 'जमा के कुल बँटवारे में अंतर',
    allocation_items_mismatch: 'जमा के हिस्सों के कुल में अंतर',
    payment_allocation_component_unknown: 'जमा का हिस्सा पहचाना नहीं गया',
    payment_allocation_ledger_mismatch: 'जमा का बँटवारा और खाता-बही अलग',
    customer_return_credit_ledger_mismatch: 'ग्राहक वापसी का उधारी समायोजन अलग',
    customer_return_cash_refund_allocation_mismatch: 'ग्राहक वापसी की नकद रकम अलग',
    customer_return_settlement_mismatch: 'ग्राहक वापसी का सेटलमेंट अलग',
    sale_ledger_source_mismatch: 'बिक्री की रकम और खाता-बही अलग',
    payment_ledger_source_mismatch: 'जमा की रकम और खाता-बही अलग',
};
const reconciliationFieldLabels = {
    principal_balance: 'मूलधन बाकी',
    interest_balance: 'लेट फीस बाकी',
    total_payable: 'कुल बाकी',
    last_financial_event_at: 'आखिरी लेन-देन',
    last_interest_cutoff_date: 'लेट फीस हिसाब की तारीख',
    payment_status: 'जमा स्थिति',
    source_ledger_entry_id: 'खाता-बही रिकॉर्ड क्रमांक',
    sale_id: 'बिक्री क्रमांक',
    payment_id: 'जमा क्रमांक',
    customer_return_id: 'वापसी क्रमांक',
    settlement_type: 'सेटलमेंट का प्रकार',
    component_type: 'खाते का हिस्सा',
};
const reconciliationMoneyKeys = /balance|payable|amount|allocated|debit|credit|interest|principal|total/i;
const reconciliationValue = (value, key = '') => {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'object' && !Array.isArray(value)) {
        const entries = Object.entries(value);
        return entries.length
            ? '<div class="financial-reconciliation-values">' + entries.map(([name, item]) =>
                '<div><span>' + esc(reconciliationFieldLabels[name] || name.replaceAll('_', ' ')) + '</span><strong>' + reconciliationValue(item, name) + '</strong></div>'
            ).join('') + '</div>'
            : '—';
    }
    if (typeof value === 'number' || (typeof value === 'string' && /^-?\\d+\\.\\d{2}$/.test(value) && reconciliationMoneyKeys.test(key))) {
        if (reconciliationMoneyKeys.test(key)) return money(value);
    }
    const labels = {
        UNPAID: 'उधार', PARTIALLY_PAID: 'आंशिक जमा', PAID: 'जमा पूरी',
        PRINCIPAL: 'मूलधन', INTEREST: 'लेट फीस',
        CASH_REFUND: 'नकद वापसी', CREDIT_ADJUSTMENT: 'उधारी समायोजन',
    };
    return esc(labels[value] || String(value));
};
const reconciliationReference = (item) => {
    const refs = [
        item.sale_id ? 'बिक्री #' + item.sale_id : '',
        item.payment_id ? 'जमा #' + item.payment_id : '',
        item.customer_return_id ? 'वापसी #' + item.customer_return_id : '',
        item.as_of_date ? 'तारीख ' + date(item.as_of_date) : '',
        item.field ? reconciliationFieldLabels[item.field] || item.field.replaceAll('_', ' ') : '',
    ].filter(Boolean);
    return refs.join(' · ');
};
const renderReconciliationDiscrepancy = (item, index) => {
    const title = reconciliationTypeLabels[item.type] || String(item.type || 'अन्य अंतर').replaceAll('_', ' ');
    const reference = reconciliationReference(item);
    return '<article class="financial-reconciliation-item"><div class="financial-reconciliation-item__top"><div><span class="badge bg-danger-lt text-danger">अंतर मिला</span><h3>' + esc(title) + '</h3></div><span class="financial-reconciliation-item__number">#' + (index + 1) + '</span></div>' +
        (reference ? '<p class="financial-reconciliation-item__reference">' + esc(reference) + '</p>' : '') +
        '<div class="financial-reconciliation-item__values"><div><span>सही होना चाहिए</span><strong>' + reconciliationValue(item.expected, item.field || item.type) + '</strong></div><div><span>अभी दर्ज है</span><strong>' + reconciliationValue(item.actual, item.field || item.type) + '</strong></div></div></article>';
};
const loadReconciliation = async (signal) => {
    const id = document.getElementById('financial-customer')?.value;
    const repairCard = document.getElementById('projection-repair-card');
    if (!id) {
        reconciliationReport = null;
        if (repairCard) repairCard.hidden = true;
        root.innerHTML = '<div class="financial-reconciliation-prompt"><i class="ti ti-user-search" aria-hidden="true"></i><h3>पहले ग्राहक चुनें</h3><p>ग्राहक का नाम खोजें। फिर उसके खाते का मिलान अपने-आप होगा।</p></div>';
        return;
    }
    const payload = await request('/reconciliation/customers/' + encodeURIComponent(id), { signal });
    const result = payload.data || {};
    const discrepancies = result.discrepancies || [];
    reconciliationReport = result;
    if (repairCard) repairCard.hidden = Boolean(result.consistent);
    if (result.consistent) {
        root.innerHTML = '<section class="financial-reconciliation-result financial-reconciliation-result--ok"><div class="financial-reconciliation-result__icon"><i class="ti ti-check" aria-hidden="true"></i></div><div><span class="badge bg-success-lt text-success">मिलान सही है</span><h2>खाता-बही और खाते का शेष बराबर है</h2><p>इस ग्राहक के खाते में जाँच के समय कोई अंतर नहीं मिला।</p></div></section>';
        showMessage('खाता-बही और खाते के शेष में कोई अंतर नहीं मिला।', 'success');
        return;
    }
    const customer = customers.find((item) => String(item.id) === String(id));
    const customerName = customer?.name_hi || customer?.name_original || customer?.name_en || 'चुना हुआ ग्राहक';
    root.innerHTML = '<section class="financial-reconciliation-result financial-reconciliation-result--warning"><div class="financial-reconciliation-result__icon"><i class="ti ti-alert-triangle" aria-hidden="true"></i></div><div><span class="badge bg-danger-lt text-danger">जाँच ज़रूरी</span><h2>' + esc(customerName) + ' के खाते में अंतर मिला</h2><p>कुल <strong>' + discrepancies.length + '</strong> अंतर मिले हैं। नीचे एक-एक करके देखें।</p></div></section>' +
        '<div class="financial-reconciliation-list">' + discrepancies.map(renderReconciliationDiscrepancy).join('') + '</div>';
    showMessage(discrepancies.length + ' अंतर मिले हैं। सुधार से पहले हर अंतर की जाँच करें।', 'error');
};
const loadAudit = async (signal) => {
    const payload = await request('/financial-audit?' + buildQuery(), { signal });
    const records = payload.data || [];
    const labels = {
        'financial.shop_interest_policy_updated': 'दुकान की लेट फीस नीति बदली',
        'financial.customer_interest_policy_updated': 'ग्राहक की विशेष दर बदली',
        'financial.customer_projection_repaired': 'खाते के शेष में सुधार',
    };
    const cards = records.map((audit) => {
        const action = labels[audit.action] || String(audit.action || 'वित्तीय बदलाव').replace(/^financial\./, '').replaceAll('_', ' ');
        const actor = audit.user?.name || 'प्रणाली';
        const record = (audit.entity_type || 'रिकॉर्ड').replaceAll('_', ' ') + ' #' + audit.entity_id;
        return '<article class="financial-audit-card"><div class="d-flex flex-wrap justify-content-between align-items-start gap-2"><strong>' + esc(action) + '</strong><span class="text-secondary small">' + date(audit.created_at) + '</span></div>' +
            '<dl class="financial-audit-card__details"><div><dt>किसने किया</dt><dd>' + esc(actor) + '</dd></div><div><dt>किस रिकॉर्ड में</dt><dd>' + esc(record) + '</dd></div></dl>' +
            '<div class="financial-audit-card__reason"><span class="text-secondary small">कारण</span><p>' + esc(audit.reason || 'कारण दर्ज नहीं है') + '</p></div></article>';
    }).join('');
    const rows = records.map((audit) => [
        date(audit.created_at), esc(audit.user?.name || 'प्रणाली'),
        esc(labels[audit.action] || String(audit.action || '').replace(/^financial\./, '').replaceAll('_', ' ')),
        esc((audit.entity_type || 'रिकॉर्ड').replaceAll('_', ' ') + ' #' + audit.entity_id), esc(audit.reason || '—'),
    ]);
    if (!records.length) renderTable([], [], 'कोई ऑडिट रिकॉर्ड नहीं मिला', 'तारीख या बदलाव का फ़िल्टर बदलकर देखें।');
    else root.innerHTML = '<div class="financial-audit-cards d-md-none">' + cards + '</div><div class="d-none d-md-block"><div class="kk-data-table-wrap" role="region" aria-label="वित्तीय ऑडिट रिकॉर्ड" tabindex="0"><table class="table table-vcenter financial-table"><thead><tr>' +
        ['समय', 'किसने किया', 'क्या बदलाव हुआ', 'रिकॉर्ड', 'कारण'].map((header) => '<th scope="col">' + esc(header) + '</th>').join('') +
        '</tr></thead><tbody>' + rows.map((row) => '<tr>' + row.map((cell) => '<td>' + cell + '</td>').join('') + '</tr>').join('') + '</tbody></table></div></div>';
    renderPagination(payload.meta);
};
const loaders = { sales: loadSales, payments: loadPayments, 'cash-movements': loadCashMovements, ledger: loadLedger, interest: loadInterest, 'interest-history': loadInterestHistory, reconciliation: loadReconciliation, audit: loadAudit };

const currentReportFilters = () => {
    const params = reportQuery();
    return Object.fromEntries(params.entries());
};
const reportFilterLabels = (filters) => {
    const labels = { ...filters };
    const village = document.getElementById('financial-village');
    if (filters.village_code && village?.selectedOptions?.[0]) labels.village = village.selectedOptions[0].textContent.trim();
    delete labels.village_code;
    delete labels.sort;
    return labels;
};
const loadAllWorkspaceReportRows = () => {
    const report = section === 'sales' ? 'sales' : 'payments';
    const filters = currentReportFilters();
    return fetchAllRegisterPages((url) => fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    }), api + '/registers/' + report, filters);
};
exportButton?.addEventListener('click', async () => {
    exportButton.disabled = true;
    try {
        const report = section === 'sales' ? 'sales' : 'payments';
        const filters = currentReportFilters();
        const { rows, summary } = await loadAllWorkspaceReportRows();
        const csv = buildFinancialReportCsv({
            report, rows, summary, filters: reportFilterLabels(filters), shopName: config.shopName || 'Kisan Khata',
        });
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'kisan-khata-' + report + '-' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        feedback.textContent = '';
    } catch (error) {
        feedback.textContent = error.message || 'CSV तैयार नहीं हो सकी।';
    } finally {
        exportButton.disabled = false;
    }
});
printButton?.addEventListener('click', async () => {
    const printWindow = window.open('', '_blank');
    if (!printWindow) {
        feedback.textContent = 'ब्राउज़र ने print window रोक दी। कृपया इस साइट के pop-ups की अनुमति दें।';
        return;
    }
    printButton.disabled = true;
    try {
        const report = section === 'sales' ? 'sales' : 'payments';
        const filters = currentReportFilters();
        const { rows, summary } = await loadAllWorkspaceReportRows();
        const html = buildFinancialRegisterPrintHtml({
            report, rows, summary, filters: reportFilterLabels(filters), shopName: config.shopName || 'Kisan Khata',
        });
        printWindow.document.open();
        printWindow.document.write(html);
        printWindow.document.close();
        window.setTimeout(() => { printWindow.focus(); printWindow.print(); }, 300);
        feedback.textContent = '';
    } catch (error) {
        printWindow.document.open();
        printWindow.document.write('<!doctype html><html lang="hi"><meta charset="utf-8"><body><p>' + esc(error.message || 'प्रिंट तैयार नहीं हो सका।') + '</p></body></html>');
        printWindow.document.close();
        feedback.textContent = error.message || 'प्रिंट तैयार नहीं हो सका।';
    } finally {
        printButton.disabled = false;
    }
});

const refresh = async ({ history = 'none', skipUnchanged = false } = {}) => {
    const queryKey = buildQuery();
    if (skipUnchanged && (queryKey === lastLoadedQuery || (activeController && queryKey === activeQuery))) {
        if (history !== 'none') syncUrl(history);
        return;
    }
    activeController?.abort();
    const controller = new AbortController();
    activeController = controller;
    activeQuery = queryKey;
    root.setAttribute('aria-busy', 'true');
    if (!root.querySelector('[data-financial-loading]')) {
        root.insertAdjacentHTML('afterbegin', '<div class="financial-loading-indicator" data-financial-loading role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> परिणाम अपडेट हो रहे हैं…</div>');
    }
    feedback.textContent = '';
    try {
        await loaders[section](controller.signal);
        lastLoadedQuery = queryKey;
        if (history !== 'none') syncUrl(history);
    } catch (error) {
        if (error.name !== 'AbortError' && activeController === controller) {
            feedback.innerHTML = '<div class="alert alert-danger d-flex align-items-center justify-content-between gap-2" role="alert"><span>' +
                esc(error.message || 'डेटा लोड नहीं हो सका।') + '</span><button type="button" class="btn btn-sm btn-outline-danger" data-financial-retry>फिर प्रयास करें</button></div>';
        }
    } finally {
        if (activeController === controller) {
            activeController = null;
            activeQuery = null;
            root.removeAttribute('aria-busy');
            root.querySelector('[data-financial-loading]')?.remove();
        }
    }
};

const formField = (label, name, control, wide = false) =>
    '<div' + (wide ? ' class="financial-form-wide"' : '') + '><label class="form-label" for="financial-' + esc(name.replace(/[^a-z0-9]+/gi, '-')) + '">' + esc(label) + '</label>' +
    control.replace('FIELD_ID', 'financial-' + esc(name.replace(/[^a-z0-9]+/gi, '-'))) + '</div>';
const formMarkup = (kind, data = {}) => {
    const formStart = '<form id="financial-drawer-form" class="financial-form-grid" method="POST" data-drawer-ajax data-idempotency action="';
    const token = '<input type="hidden" name="_token" value="' + esc(csrf) + '">';
    if (kind === 'sale') {
        return formStart + esc(api + '/sales') + '" data-confirm="क्या आप इस बिक्री को पोस्ट करना चाहते हैं?" data-confirm-title="बिक्री की पुष्टि करें" data-confirm-action="हाँ, बिक्री पोस्ट करें">' + token +
            formField('ग्राहक', 'customer_id', '<select id="FIELD_ID" class="form-select" name="customer_id" required data-customer-searchable><option value="">ग्राहक चुनें</option>' + customerOptions() + '</select>') +
            formField('बिक्री तारीख', 'sale_date', '<input id="FIELD_ID" class="form-control" type="date" name="sale_date" value="' + new Date().toLocaleDateString('en-CA') + '" required>') +
            '<div class="financial-form-wide"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><label class="form-label mb-0">सामान जोड़ें</label><div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-success" data-sale-camera-start><i class="ti ti-scan me-1"></i> बारकोड स्कैन करें</button><button type="button" class="btn btn-outline-primary" data-sale-add-item><i class="ti ti-plus me-1"></i> सामान चुनें</button></div></div><div class="text-secondary small mb-2" data-sale-camera-hint>मोबाइल से बारकोड स्कैन करें या सामान चुनें।</div><div class="mb-2" data-sale-camera-panel hidden><video class="w-100 rounded border" data-sale-camera-video autoplay muted playsinline style="max-height:240px;object-fit:cover"></video><button type="button" class="btn btn-outline-danger btn-sm mt-2" data-sale-camera-stop>स्कैन रोकें</button></div><div data-scanner-sale-feedback class="small mb-2" role="status" aria-live="polite"></div><div data-sale-items><div class="text-secondary small">सामान लोड हो रहा है…</div></div><div class="d-flex justify-content-between align-items-center border-top pt-2 mt-2"><span class="text-secondary">सामान की कुल रकम</span><strong data-sale-product-total>₹0.00</strong></div></div>' +
            formField('कीमत (डिस्काउंट के बाद) (₹)', 'amount', '<input id="FIELD_ID" class="form-control" type="number" name="amount" min="0.01" max="999999999999.99" step="0.01" inputmode="decimal" required><div class="form-hint" data-sale-amount-hint>बिना उत्पाद चुने सामान्य बिक्री राशि दर्ज करें।</div>') +
            formField('भुगतान स्थिति', 'payment_choice', '<select id="FIELD_ID" class="form-select" name="payment_choice" required><option value="UNPAID">उधार</option><option value="PAID">नकद</option></select>') +
            formField('विवरण', 'description', '<textarea id="FIELD_ID" class="form-control" name="description" rows="3" maxlength="5000"></textarea>', true) + '</form>';
    }
    if (kind === 'payment') {
        return formStart.replace('class="financial-form-grid"', 'class="financial-form-grid financial-payment-form"') + esc(api + '/payments') + '" data-confirm="क्या आप यह जमा पोस्ट करना चाहते हैं?">' + token +
            '<div class="financial-payment-form__intro financial-form-wide"><span class="financial-payment-form__step">1</span><div><strong>किस ग्राहक ने जमा किया?</strong><p>पहले ग्राहक चुनें, फिर जमा की रकम भरें।</p></div></div>' +
            formField('ग्राहक', 'customer_id', '<select id="FIELD_ID" class="form-select" name="customer_id" required data-customer-searchable><option value="">ग्राहक चुनें</option>' + customerOptions() + '</select>', true) +
            '<div class="financial-payment-form__amount-wrap financial-form-wide">' +
            formField('जमा राशि (₹)', 'amount', '<input id="FIELD_ID" class="form-control financial-payment-amount" type="number" name="amount" min="0.01" max="999999999999.99" step="0.01" inputmode="decimal" placeholder="जैसे 500" required>', true) +
            '</div>' +
            formField('जमा की तारीख', 'payment_date', '<input id="FIELD_ID" class="form-control" type="date" name="payment_date" value="' + new Date().toLocaleDateString('en-CA') + '" required>') +
            formField('जमा का माध्यम', 'payment_method', '<select id="FIELD_ID" class="form-select" name="payment_method"><option value="">माध्यम चुनें</option><option value="CASH">नकद</option><option value="UPI">यूपीआई</option><option value="BANK">बैंक</option><option value="CHEQUE">चेक</option></select>') +
            '<details class="financial-payment-optional financial-form-wide"><summary>अन्य जानकारी (वैकल्पिक)</summary><div class="financial-payment-optional__fields">' +
            formField('संदर्भ क्रमांक', 'reference_number', '<input id="FIELD_ID" class="form-control" name="reference_number" maxlength="128" placeholder="UPI / बैंक संदर्भ क्रमांक">') +
            formField('विवरण', 'description', '<textarea id="FIELD_ID" class="form-control" name="description" rows="3" maxlength="5000" placeholder="कोई अतिरिक्त जानकारी"></textarea>', true) +
            '</div></details></form>';
    }
    if (kind === 'revise-sale') {
        const revisionFormStart = formStart.replace('class="financial-form-grid"', 'class="financial-form-grid financial-revision-form"');
        const items = data.items || [];
        const rows = items.map((item, index) =>
            '<div class="row g-2 align-items-end mb-2" data-sale-item-row>' +
            '<input type="hidden" name="items[' + index + '][product_id]" value="' + esc(item.product_id) + '">' +
            '<input type="hidden" name="items[' + index + '][lineage_key]" value="' + esc(item.lineage_key) + '">' +
            '<div class="col-12 col-md-5"><label class="form-label">उत्पाद</label><div class="form-control-plaintext">' + esc(item.product_name) + ' · ' + esc(item.unit_name) + '</div></div>' +
            '<div class="col-6 col-md-3"><label class="form-label">मौजूदा कीमत</label><div class="form-control-plaintext">' + money(item.unit_price) + '</div></div>' +
            '<div class="col-6 col-md-2"><label class="form-label">मात्रा</label><input class="form-control" type="number" min="0.001" step="0.001" name="items[' + index + '][quantity]" value="' + esc(item.quantity) + '" required data-revision-quantity data-unit-price="' + esc(item.unit_price) + '"></div>' +
            '<div class="col-12 col-md-2"><button type="button" class="btn btn-outline-danger w-100" data-sale-remove-item>हटाएँ</button></div></div>'
        ).join('');
        return revisionFormStart + esc(api + '/sales/' + data.id + '/revision') + '" data-confirm="क्या आप बिक्री और उसके उत्पाद संशोधित करना चाहते हैं?">' + token +
            '<input type="hidden" name="items_present" value="1">' +
            formField('नया विवरण', 'description', '<textarea id="FIELD_ID" class="form-control" name="description" rows="3" maxlength="5000">' + esc(data.description || '') + '</textarea>', true) +
            '<div class="financial-form-wide"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><label class="form-label mb-0">बिक्री के उत्पाद</label><div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm btn-outline-primary" data-revision-add-item><i class="ti ti-plus me-1" aria-hidden="true"></i> उत्पाद जोड़ें</button><button type="button" class="btn btn-sm btn-outline-success" data-sale-camera-start><i class="ti ti-scan me-1" aria-hidden="true"></i> बारकोड स्कैन करें</button></div></div><div class="small text-secondary mb-2" data-sale-camera-hint>मोबाइल कैमरे से उत्पाद का barcode स्कैन करें।</div><div class="small mb-2" data-scanner-sale-feedback aria-live="polite"></div><div class="border rounded p-2 mb-2" data-sale-camera-panel hidden><video class="w-100 rounded" data-sale-camera-video autoplay muted playsinline></video><button type="button" class="btn btn-outline-secondary btn-sm mt-2" data-sale-camera-stop disabled>स्कैन रोकें</button></div><div data-revision-items>' + rows + '</div><div class="text-secondary small mt-2">पुरानी कीमत और बिक्री की वित्तीय राशि नहीं बदलेगी। कम मात्रा पर मूल बैच में Stock Return और बढ़ी मात्रा पर FEFO Stock Out दर्ज होगा।</div></div>' +
            '<div class="financial-form-wide"><strong>बिक्री की मूल राशि: ' + money(data.amount) + '</strong><div class="text-secondary small">उत्पादों का संशोधित कुल मूल्य इस राशि से कम नहीं हो सकता।</div></div>' +
            formField('संशोधन का कारण', 'reason', '<input id="FIELD_ID" class="form-control" name="reason" minlength="1" maxlength="500" required>', true) + '</form>';
    }
    return formStart.replace('class="financial-form-grid"', 'class="financial-form-grid financial-payment-correction"') + esc(api + '/customers/' + data.customerId + '/payments/' + data.id + '/correction') + '" data-confirm="मूल जमा #' + esc(data.paymentNumber || data.id) + ' वापस होगी। क्या आप आगे बढ़ना चाहते हैं?" data-optional-nested-amount="replacement[amount]">' + token +
        '<section class="financial-correction-original financial-form-wide"><div class="financial-correction-original__eyebrow">जिस जमा में सुधार करना है</div><strong class="financial-correction-original__amount">' + money(data.paymentAmount || 0) + '</strong><div class="fw-semibold">' + esc(data.customerName || '—') + '</div><div class="text-secondary small">जमा क्रमांक #' + esc(data.paymentNumber || data.id) + '</div></section>' +
        '<div class="financial-correction-step financial-form-wide"><span class="financial-payment-form__step">1</span><div><strong>वापसी का कारण</strong><p>यह जमा क्यों वापस की जा रही है? कारण लिखना ज़रूरी है।</p></div></div>' +
        formField('कारण', 'reason', '<textarea id="FIELD_ID" class="form-control" name="reason" rows="3" minlength="1" maxlength="500" placeholder="जैसे गलत राशि दर्ज हो गई थी" required></textarea>', true) +
        '<details class="financial-payment-optional financial-payment-replacement financial-form-wide"><summary><span><strong>नई जमा से बदलना है?</strong><small>यदि ग्राहक की सही जमा दोबारा दर्ज करनी है, तो यहाँ भरें।</small></span></summary><div class="financial-payment-optional__fields">' +
        formField('नई जमा राशि (₹)', 'replacement.amount', '<input id="FIELD_ID" class="form-control" type="number" name="replacement[amount]" min="0.01" step="0.01" inputmode="decimal" placeholder="नई सही राशि">') +
        formField('नई जमा का माध्यम', 'replacement.payment_method', '<select id="FIELD_ID" class="form-select" name="replacement[payment_method]"><option value="">माध्यम चुनें</option><option value="CASH">नकद</option><option value="UPI">यूपीआई</option><option value="BANK">बैंक</option><option value="CHEQUE">चेक</option></select>') +
        '<p class="form-hint mb-0">इसे खाली छोड़ने पर केवल मूल जमा वापस होगी।</p></div></details></form>';
};
const detailValue = (value) => value === null || value === undefined || value === '' ? '—' : esc(value);
const detailRow = (label, value) => '<div class="d-flex justify-content-between gap-3 py-2 border-bottom"><span class="text-secondary">' + esc(label) + '</span><strong class="text-end">' + detailValue(value) + '</strong></div>';
const renderFinancialSummaryCard = ({ tone, title, badge, status, amount, dateLabel, dateValue, customer, numberLabel, number, method, reference, description, createdAt }) => {
    const meta = [
        dateValue ? '<div><span class="text-secondary small">' + esc(dateLabel) + '</span><strong class="d-block">' + esc(dateValue) + '</strong></div>' : '',
        method ? '<div><span class="text-secondary small">माध्यम</span><strong class="d-block">' + esc(method) + '</strong></div>' : '',
    ].filter(Boolean).join('');
    const optionalRows = [
        reference ? detailRow('संदर्भ क्रमांक', reference) : '',
        description ? detailRow('विवरण', description) : '',
    ].filter(Boolean).join('');
    return '<section class="card border-0 mb-4 financial-summary-card financial-summary-card--' + esc(tone) + '"><div class="card-body p-3 p-md-4">' +
        '<div class="d-flex align-items-start justify-content-between gap-3 mb-3"><div><div class="text-secondary small mb-1">' + esc(title) + '</div><div class="d-flex align-items-center gap-2 flex-wrap"><span class="badge financial-summary-card__badge">' + esc(badge) + '</span>' + (status ? '<span class="badge bg-success-lt text-success">' + esc(status) + '</span>' : '') + '</div></div>' +
        '<div class="text-end"><div class="text-secondary small">कुल राशि</div><div class="h1 mb-0 financial-summary-card__amount">' + money(amount) + '</div></div></div>' +
        '<div class="row g-3 mb-3">' + meta + '</div>' +
        '<div class="border-top pt-3"><div class="text-secondary small mb-1">ग्राहक</div><div class="fw-bold">' + detailValue(customer) + '</div>' +
        '<div class="text-secondary small mt-2">' + esc(numberLabel) + '</div><div class="fw-semibold text-break">' + detailValue(number) + '</div></div>' +
        (optionalRows ? '<div class="mt-3">' + optionalRows + '</div>' : '') +
        (createdAt ? '<div class="text-secondary small border-top mt-3 pt-2">दर्ज किया गया: ' + esc(createdAt) + '</div>' : '') +
        '</div></section>';
};
const renderSaleDetails = (sale, returnEligibility = null) => {
    const customer = sale.customer || {};
    const allocations = (sale.allocation_items || []).filter((item) => item.payment?.payment_type !== 'SALE_DAY_AUTO');
    const ledgerEntries = sale.ledger_entries || [];
    const revisions = sale.revisions || [];

    const paymentGroups = new Map();
    allocations.forEach((item, index) => {
        const payment = item.payment || {};
        const key = payment.id ?? payment.payment_number ?? 'allocation-' + index;
        const group = paymentGroups.get(key) || {
            payment,
            amountCents: 0n,
        };
        group.amountCents += decimalToCents(item.amount);
        paymentGroups.set(key, group);
    });

    const lifecycleGroups = new Map();
    ledgerEntries.filter((entry) => entry.entry_kind !== 'INTEREST').forEach((entry) => {
        const kind = entry.entry_kind;
        let key = String(entry.id);
        if (kind === 'INTEREST') {
            key = 'INTEREST:' + (entry.financial_transaction_id ?? entry.effective_date ?? entry.id);
        } else if (kind === 'CAPITALIZATION') {
            key = 'CAPITALIZATION:' + (entry.financial_transaction_id ?? entry.effective_date ?? entry.id);
        } else if (kind === 'PAYMENT' || kind === 'PAYMENT_REVERSAL' || kind === 'REVERSAL') {
            key = kind + ':' + (entry.payment_id ?? entry.financial_transaction_id ?? entry.id);
        }

        const group = lifecycleGroups.get(key) || {
            kind,
            entries: [],
            date: entry.effective_date,
            firstId: Number(entry.id) || 0,
        };
        group.entries.push(entry);
        if (String(entry.effective_date || '') < String(group.date || '')) group.date = entry.effective_date;
        group.firstId = Math.min(group.firstId, Number(entry.id) || group.firstId);
        lifecycleGroups.set(key, group);
    });

    const lifecycleEvents = [...lifecycleGroups.values()].map((group) => {
        const debitCents = group.entries.reduce((total, entry) => total + decimalToCents(entry.debit_amount), 0n);
        const creditCents = group.entries.reduce((total, entry) => total + decimalToCents(entry.credit_amount), 0n);
        let label;
        let amountCents;

        switch (group.kind) {
        case 'SALE':
            label = 'बिक्री दर्ज';
            amountCents = debitCents || creditCents;
            break;
        case 'CAPITALIZATION':
            label = 'लेट फीस मूलधन में जोड़ी गई';
            amountCents = debitCents > creditCents ? debitCents : creditCents;
            break;
        case 'PAYMENT':
            label = 'भुगतान से इस बिक्री में जमा';
            amountCents = creditCents || debitCents;
            break;
        case 'PAYMENT_REVERSAL':
        case 'REVERSAL':
            label = 'भुगतान वापसी / रिवर्सल';
            amountCents = debitCents > creditCents ? debitCents : creditCents;
            break;
        default:
            label = entryKindLabel(group.kind);
            amountCents = debitCents || creditCents;
        }

        const paymentEntry = group.kind === 'PAYMENT'
            ? group.entries.find((entry) => entry.payment_id !== null && entry.payment_id !== undefined)
            : null;
        const paymentGroup = paymentEntry
            ? [...paymentGroups.values()].find(({ payment }) => String(payment.id) === String(paymentEntry.payment_id))
            : null;
        const paymentNumber = paymentGroup?.payment?.payment_number;
        const paymentTotal = paymentGroup?.payment?.amount;
        const allocatedAmount = amountCents === 0n ? null : money(Number(centsToDecimal(amountCents)));
        const paymentSentence = paymentGroup
            ? 'भुगतान क्रमांक ' + detailValue(paymentNumber) + ' में प्राप्त <strong>' + money(paymentTotal) +
                '</strong> में से इस बिक्री के लिए <strong>' + allocatedAmount + '</strong> जमा किए गए।'
            : null;
        let sentence;
        switch (group.kind) {
        case 'SALE':
            sentence = date(group.date) + ' को <strong>' + allocatedAmount + '</strong> की उधार बिक्री दर्ज हुई।';
            break;
        case 'CAPITALIZATION':
            sentence = date(group.date) + ' को <strong>' + allocatedAmount + '</strong> की लेट फीस बकाया मूलधन में जोड़ दी गई।';
            break;
        case 'PAYMENT':
            sentence = date(group.date) + ' को ' + (paymentSentence ||
                'इस बिक्री के लिए <strong>' + allocatedAmount + '</strong> का भुगतान प्राप्त हुआ।');
            break;
        case 'PAYMENT_REVERSAL':
        case 'REVERSAL':
            sentence = date(group.date) + ' को <strong>' + allocatedAmount + '</strong> का भुगतान रद्द / वापस किया गया।';
            break;
        default:
            sentence = date(group.date) + ' को ' + detailValue(label) + ' के रूप में <strong>' + allocatedAmount + '</strong> दर्ज हुए।';
        }

        return {
            date: group.date,
            firstId: group.firstId,
            sentence,
        };
    }).sort((a, b) => String(a.date || '').localeCompare(String(b.date || '')) || a.firstId - b.firstId);

    const lifecycleRows = lifecycleEvents.map((event) =>
        '<div class="d-flex align-items-start gap-2 py-2 border-bottom">' +
        '<span class="text-primary mt-1" aria-hidden="true"><i class="ti ti-circle-check"></i></span>' +
        '<p class="mb-0">' + event.sentence + '</p></div>'
    ).join('');
    const returnRows = (sale.customer_returns || []).map((customerReturn) => '<tr><td data-label="वापसी नंबर"><button type="button" class="btn btn-link p-0 fw-semibold" data-customer-return-detail="' + esc(customerReturn.id) + '">' + detailValue(customerReturn.return_number) + '</button></td><td data-label="तारीख">' + date(customerReturn.return_date) + '</td><td data-label="कुल राशि" class="text-end">' + money(customerReturn.return_amount) + '</td><td data-label="नकद रिफंड" class="text-end">' + money(customerReturn.cash_refund_amount) + '</td><td data-label="उधारी समायोजन" class="text-end">' + money(customerReturn.credit_adjustment_amount) + '</td><td data-label="उत्पाद">' + (customerReturn.items || []).map((item) => esc(item.product_name) + ' · ' + esc(item.quantity) + ' ' + esc(item.unit_name)).join('<br>') + '</td></tr>').join('');

    const latestItemRevision = (sale.items || []).reduce((max, item) => Math.max(max, Number(item.revision_number || 0)), 0);
    const currentItems = (sale.items || []).filter((item) => Number(item.revision_number || 0) === latestItemRevision);
    const itemRows = currentItems.map((item) =>
        '<tr><td data-label="उत्पाद">' + detailValue(item.product_name) + '</td><td data-label="इकाई">' + detailValue(item.unit_name) + '</td><td data-label="मात्रा" class="text-end">' + detailValue(item.quantity) + '</td><td data-label="दर" class="text-end">' + money(item.unit_price) + '</td><td data-label="कुल" class="text-end">' + money(item.line_total) + '</td></tr>'
    ).join('');
    const revisionRows = revisions.map((revision) => {
        const revisedItems = revision.new_values?.items || [];
        const itemSummary = revisedItems.length
            ? revisedItems.map((item) => esc(item.product_name) + ' · ' + esc(item.quantity) + ' ' + esc(item.unit_name)).join('<br>')
            : '—';
        return '<tr><td data-label="Version">' + detailValue(revision.revision_number) + '</td><td data-label="तारीख">' + date(revision.changed_at) + '</td><td data-label="किसने बदला">' + detailValue(revision.actor?.name || revision.changed_by) + '</td><td data-label="कारण">' + detailValue(revision.correction_reason) + '</td><td data-label="नया विवरण">' + detailValue(revision.new_values?.description) + '</td><td data-label="संशोधित उत्पाद">' + itemSummary + '</td></tr>';
    }).join('');
    const autoPayment = sale.sale_day_payment || null;
    const isCashSale = Boolean(autoPayment);
    const saleSummary = renderFinancialSummaryCard({
        tone: isCashSale ? 'cash' : 'credit',
        title: 'बिक्री जानकारी',
        badge: isCashSale ? 'नगद बिक्री' : 'उधार बिक्री',
        status: !isCashSale && sale.payment_status === 'PAID' ? 'पूर्ण भुगतान प्राप्त' : null,
        amount: sale.amount,
        dateLabel: 'बिक्री की तारीख',
        dateValue: date(sale.sale_date),
        customer: customer.name_hi || customer.name_original || customer.name_en,
        numberLabel: 'बिक्री क्रमांक',
        number: sale.sale_number,
        method: isCashSale && autoPayment?.payment_method ? paymentMethodLabel(autoPayment.payment_method) : null,
        description: sale.description,
        createdAt: sale.posted_at ? new Date(sale.posted_at).toLocaleString('en-IN') : null,
    });
    return '<div class="financial-sale-details">' + saleSummary +
        (itemRows ? '<section class="mb-4 financial-detail-section financial-detail-section--products"><h3 class="h4 mb-2">बिक्री के उत्पाद</h3><div class="kk-data-table-wrap"><table class="table table-sm financial-table"><thead><tr><th>उत्पाद</th><th>इकाई</th><th class="text-end">मात्रा</th><th class="text-end">दर</th><th class="text-end">कुल</th></tr></thead><tbody>' + itemRows + '</tbody></table></div><p class="text-end fw-semibold mb-0">उत्पादों का कुल मूल्य: ' + money(sale.product_total || 0) + '</p></section>' : '') +
        '<section class="mb-4 financial-detail-section financial-detail-section--ledger"><h3 class="h4 mb-2">खाता-बही संदर्भ</h3>' +
        '<p class="text-secondary small">इस बिक्री से जुड़े लेन-देन का तारीखवार विवरण।</p>' +
        (lifecycleRows ? '<div class="sale-lifecycle-timeline">' + lifecycleRows + '</div>' : '<p class="text-secondary small">खाता-बही का विवरण उपलब्ध नहीं है।</p>') + '</section>' +
        '<section class="mb-4 financial-detail-section financial-detail-section--returns"><h3 class="h4 mb-2">ग्राहक वापसी का इतिहास</h3>' + (returnRows ? '<div class="kk-data-table-wrap"><table class="table table-sm financial-table"><thead><tr><th>वापसी नंबर</th><th>तारीख</th><th class="text-end">कुल राशि</th><th class="text-end">नकद रिफंड</th><th class="text-end">उधारी समायोजन</th><th>उत्पाद</th></tr></thead><tbody>' + returnRows + '</tbody></table></div>' : '<p class="text-secondary small">इस बिक्री पर अभी कोई वापसी दर्ज नहीं है।</p>') + '</section>' +
        '<section class="financial-detail-section financial-detail-section--revisions"><h3 class="h4 mb-2">संशोधन का इतिहास</h3>' +
        (revisionRows ? '<div class="kk-data-table-wrap"><table class="table table-sm financial-table"><thead><tr><th>Version</th><th>तारीख</th><th>किसने बदला</th><th>कारण</th><th>नया विवरण</th><th>संशोधित उत्पाद</th></tr></thead><tbody>' + revisionRows + '</tbody></table></div>' : '<p class="text-secondary small">कोई revision दर्ज नहीं है।</p>') + '</section>' + (['owner', 'manager'].includes(config.role) && returnEligibility?.return_enabled ? '<section class="border rounded p-3 mt-4"><div class="d-flex flex-wrap align-items-center justify-content-between gap-2"><div><h3 class="h4 mb-1">ग्राहक वापसी</h3><p class="text-secondary small mb-0">शेष वापसी योग्य राशि ' + money(returnEligibility.remaining_return_amount) + ' · उपलब्ध नकद रिफंड ' + money(returnEligibility.cash_refund_available) + ' · उधारी समायोजन ' + money(returnEligibility.credit_adjustment_available) + '</p></div><button type="button" class="btn btn-outline-primary" data-customer-return-open="' + esc(sale.id) + '"><i class="ti ti-arrow-back-up me-1" aria-hidden="true"></i> वापसी दर्ज करें</button></div></section>' : '') + '</div>';
};
const renderPaymentDetails = (payment) => {
    const customer = payment.customer || {};
    const items = payment.allocation?.items || [];
    const ledgerEntries = payment.ledger_entries || [];
    const revisions = payment.revisions || [];
    const transaction = payment.financial_transaction;
    const relatedPayment = payment.reversed_payment || payment.replacement_for_payment;
    const allocationBySale = new Map();
    items.forEach((item) => {
        const sale = item.sale || {};
        const key = sale.id ?? item.sale_id ?? sale.sale_number ?? 'unknown';
        const group = allocationBySale.get(key) || { sale, amountCents: 0n };
        group.amountCents += decimalToCents(item.amount);
        allocationBySale.set(key, group);
    });
    const allocationSentences = [...allocationBySale.values()].map(({ sale, amountCents }) =>
        (sale.sale_number ? 'बिक्री क्रमांक ' + detailValue(sale.sale_number) : 'इस बिक्री') +
        ' में <strong>' + money(Number(centsToDecimal(amountCents))) + '</strong> जमा किए गए'
    );
    const ledgerGroups = new Map();
    ledgerEntries.forEach((entry) => {
        const kind = entry.entry_kind;
        const key = [kind, entry.financial_transaction_id ?? entry.payment_id ?? entry.effective_date ?? entry.id].join(':');
        const group = ledgerGroups.get(key) || { kind, entries: [], date: entry.effective_date, firstId: Number(entry.id) || 0 };
        group.entries.push(entry);
        if (String(entry.effective_date || '') < String(group.date || '')) group.date = entry.effective_date;
        group.firstId = Math.min(group.firstId, Number(entry.id) || group.firstId);
        ledgerGroups.set(key, group);
    });
    const ledgerEvents = [...ledgerGroups.values()].map((group) => {
        const debitCents = group.entries.reduce((total, entry) => total + decimalToCents(entry.debit_amount), 0n);
        const creditCents = group.entries.reduce((total, entry) => total + decimalToCents(entry.credit_amount), 0n);
        const amountCents = debitCents > creditCents ? debitCents : creditCents;
        const amount = money(Number(centsToDecimal(amountCents)));
        let sentence;
        switch (group.kind) {
        case 'PAYMENT':
            sentence = date(group.date) + ' को भुगतान क्रमांक <strong>' + detailValue(payment.payment_number) +
                '</strong> से <strong>' + money(payment.amount) + '</strong> प्राप्त हुए' +
                (allocationSentences.length ? '। इसमें से ' + allocationSentences.join(' और ') + '।' : '।');
            break;
        case 'PAYMENT_REVERSAL':
        case 'REVERSAL':
            sentence = date(group.date) + ' को भुगतान क्रमांक <strong>' + detailValue(payment.payment_number) +
                '</strong> की <strong>' + amount + '</strong> राशि वापस / रद्द की गई।';
            break;
        case 'CAPITALIZATION':
            sentence = date(group.date) + ' को <strong>' + amount + '</strong> की लेट फीस बकाया मूलधन में जोड़ दी गई।';
            break;
        case 'INTEREST':
            sentence = date(group.date) + ' को <strong>' + amount + '</strong> की लेट फीस दर्ज हुई।';
            break;
        default:
            sentence = date(group.date) + ' को <strong>' + amount + '</strong> की ' + detailValue(entryKindLabel(group.kind)) + ' प्रविष्टि दर्ज हुई।';
        }
        return { date: group.date, firstId: group.firstId, sentence };
    }).sort((a, b) => String(a.date || '').localeCompare(String(b.date || '')) || a.firstId - b.firstId);
    const ledgerRows = ledgerEvents.map((event) =>
        '<div class="d-flex align-items-start gap-2 py-2 border-bottom"><span class="text-primary mt-1" aria-hidden="true"><i class="ti ti-circle-check"></i></span><p class="mb-0">' + event.sentence + '</p></div>'
    ).join('');
    const revisionRows = revisions.map((revision) => {
        const reversal = revision.reversal_payment || {};
        const replacement = revision.replacement_payment || {};
        const oldSnapshot = revision.old_values || {};
        const newSnapshot = revision.new_values || {};
        const snapshotLabel = (snapshot) => snapshot.payment_number
            ? snapshot.payment_number + ' · ' + money(snapshot.amount) + ' · ' + paymentMethodLabel(snapshot.payment_method)
            : '—';
        return '<tr><td data-label="संस्करण">' + detailValue(revision.revision_number) + '</td><td data-label="सुधार का प्रकार">' + detailValue(revision.revision_type) + '</td><td data-label="तारीख">' + (revision.changed_at ? new Date(revision.changed_at).toLocaleString('en-IN') : '—') + '</td><td data-label="किसने किया">' + detailValue(revision.actor?.name || revision.changed_by) + '</td><td data-label="कारण">' + detailValue(revision.correction_reason) + '</td><td data-label="पहले">' + detailValue(snapshotLabel(oldSnapshot)) + '</td><td data-label="बाद में">' + detailValue(snapshotLabel(newSnapshot)) + '</td><td data-label="रिवर्सल">' + detailValue(reversal.payment_number) + (reversal.payment_number ? ' · ' + money(reversal.amount) : '') + '</td><td data-label="नई जमा">' + detailValue(replacement.payment_number) + (replacement.payment_number ? ' · ' + money(replacement.amount) : '') + '</td></tr>';
    }).join('');
    const paymentSummary = renderFinancialSummaryCard({
        tone: 'payment',
        title: 'भुगतान जानकारी',
        badge: paymentTypeLabel(payment.payment_type) || 'भुगतान प्राप्त',
        amount: payment.amount,
        dateLabel: 'भुगतान की तारीख',
        dateValue: date(payment.payment_date),
        customer: customer.name_hi || customer.name_original || customer.name_en,
        numberLabel: 'जमा क्रमांक',
        number: payment.payment_number,
        method: paymentMethodLabel(payment.payment_method),
        reference: payment.reference_number,
        description: payment.description,
        createdAt: payment.posted_at ? new Date(payment.posted_at).toLocaleString('en-IN') : null,
    });
    return '<div class="financial-payment-details">' + paymentSummary +
        (payment.source_sale ? '<section class="mb-4"><h3 class="h4 mb-2">संबंधित Sale</h3>' + detailRow('बिक्री क्रमांक', payment.source_sale.sale_number) + detailRow('बिक्री तारीख / राशि', date(payment.source_sale.sale_date) + ' · ' + money(payment.source_sale.amount)) + detailRow('स्थिति', saleStatusLabel(payment.source_sale.payment_status)) + '</section>' : '') +
        '<section class="mb-4"><h3 class="h4 mb-2">खाता-बही संदर्भ</h3>' +
        '<p class="text-secondary small">इस भुगतान से जुड़े लेन-देन का तारीखवार विवरण।</p>' +
        (ledgerRows ? '<div class="payment-lifecycle-timeline">' + ledgerRows + '</div>' : '<p class="text-secondary small">खाता-बही का विवरण उपलब्ध नहीं है।</p>') + '</section>' +
        '<section class="mb-4"><h3 class="h4 mb-2">सुधार का इतिहास</h3>' +
        (revisionRows ? '<div class="kk-data-table-wrap financial-payment-revisions"><table class="table table-sm financial-table"><thead><tr><th>संस्करण</th><th>सुधार का प्रकार</th><th>तारीख</th><th>किसने किया</th><th>कारण</th><th>पहले</th><th>बाद में</th><th>रिवर्सल</th><th>नई जमा</th></tr></thead><tbody>' + revisionRows + '</tbody></table></div>' : '<p class="text-secondary small">कोई correction दर्ज नहीं है।</p>') + '</section>' +
        (relatedPayment ? '<section><h3 class="h4 mb-2">संबंधित मूल भुगतान</h3>' + detailRow('जमा क्रमांक', relatedPayment.payment_number) + detailRow('प्रकार', paymentTypeLabel(relatedPayment.payment_type)) + detailRow('तारीख / राशि', date(relatedPayment.payment_date) + ' · ' + money(relatedPayment.amount)) + '</section>' : '') +
        '</div>';
};
const openPaymentDetails = async (paymentId) => {
    const drawerRoot = getDrawerRoot();
    if (!drawerRoot) return;
    const body = drawerRoot.querySelector('.kk-drawer-body');
    const submit = drawerRoot.querySelector('[data-financial-drawer-submit]');
    if (submit) submit.hidden = true;
    body.innerHTML = '<div class="d-flex align-items-center gap-2 text-secondary" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> भुगतान विवरण लोड हो रहा है…</div>';
    drawerRoot.dispatchEvent(new CustomEvent('kk-drawer:open', { bubbles: true, detail: { title: 'भुगतान विवरण', width: 'wide' } }));
    try {
        const payload = await request('/payments/' + encodeURIComponent(paymentId));
        body.innerHTML = renderPaymentDetails(payload.data || {});
    } catch (error) {
        body.innerHTML = '<div class="alert alert-danger" role="alert">' + esc(error.message || 'भुगतान विवरण लोड नहीं हो सका।') + '</div><button type="button" class="btn btn-outline-secondary" data-payment-details-retry>फिर प्रयास करें</button>';
        body.querySelector('[data-payment-details-retry]')?.addEventListener('click', () => openPaymentDetails(paymentId));
    }
};
const openCustomerReturnDetails = async (returnId) => {
    const drawerRoot = getDrawerRoot();
    if (!drawerRoot) return;
    const body = drawerRoot.querySelector('.kk-drawer-body');
    const submit = drawerRoot.querySelector('[data-financial-drawer-submit]');
    if (submit) submit.hidden = true;
    body.innerHTML = '<div class="text-secondary" role="status">वापसी का विवरण लोड हो रहा है…</div>';
    drawerRoot.dispatchEvent(new CustomEvent('kk-drawer:open', { bubbles: true, detail: { title: 'ग्राहक वापसी का विवरण', width: 'wide' } }));
    try {
        const [detailPayload, historyPayload] = await Promise.all([
            request('/customer-returns/' + encodeURIComponent(returnId)),
            request('/customer-returns/' + encodeURIComponent(returnId) + '/history'),
        ]);
        const itemRows = (detailPayload.data?.items || []).map((item) => {
            const dispositions = (item.dispositions || []);
            const dispositionCards = dispositions.map((entry) =>
                '<div class="border rounded p-2 mb-2"><div class="d-flex justify-content-between gap-2"><strong>बैच ' + detailValue(entry.batch_code || entry.batch_id) + '</strong><span class="fw-semibold">' + detailValue(entry.quantity) + ' ' + detailValue(item.unit_name) + '</span></div><div class="text-secondary small mt-1">' + detailValue(entry.disposition) + ' · समाप्ति: ' + date(entry.expiry_date) + '</div></div>'
            ).join('');
            const dispositionRows = dispositions.map((entry) =>
                '<tr><td>' + detailValue(entry.batch_code || entry.batch_id) + '</td><td>' + detailValue(entry.disposition) + '</td><td class="text-end">' + detailValue(entry.quantity) + ' ' + detailValue(item.unit_name) + '</td><td>' + date(entry.expiry_date) + '</td></tr>'
            ).join('');
            return '<section class="border rounded p-3 mb-3"><div class="fw-semibold">' + detailValue(item.product_name) + '</div><div class="text-secondary small mb-2">वापसी मात्रा: ' + detailValue(item.quantity) + ' ' + detailValue(item.unit_name) + ' · दर: ' + money(item.unit_price) + '</div>' +
                '<div class="d-md-none">' + (dispositionCards || '<p class="text-secondary small mb-0">बैच विवरण उपलब्ध नहीं है।</p>') + '</div>' +
                '<div class="kk-data-table-wrap d-none d-md-block"><table class="table table-sm financial-table"><thead><tr><th>बैच</th><th>स्थिति</th><th class="text-end">मात्रा</th><th>समाप्ति</th></tr></thead><tbody>' + dispositionRows + '</tbody></table></div></section>';
        }).join('');
        const settlementEntries = detailPayload.data?.settlements || [];
        const settlements = settlementEntries.map((entry) => '<tr><td>' + detailValue(entry.type) + '</td><td class="text-end">' + money(entry.amount) + '</td></tr>').join('');
        const settlementCards = settlementEntries.map((entry) => '<div class="d-flex justify-content-between align-items-center gap-3 border rounded p-3 mb-2"><span>' + detailValue(entry.type) + '</span><strong>' + money(entry.amount) + '</strong></div>').join('');
        const refundEntries = detailPayload.data?.refund_allocations || [];
        const refunds = refundEntries.map((entry) => '<tr><td>' + detailValue(entry.payment_number) + '</td><td>' + date(entry.payment_date) + '</td><td>' + detailValue(entry.payment_type) + '</td><td class="text-end">' + money(entry.amount) + '</td></tr>').join('');
        const refundCards = refundEntries.map((entry) => '<div class="border rounded p-3 mb-2"><div class="d-flex justify-content-between gap-2"><strong>' + detailValue(entry.payment_number) + '</strong><strong>' + money(entry.amount) + '</strong></div><div class="text-secondary small mt-1">' + date(entry.payment_date) + ' · ' + detailValue(entry.payment_type) + '</div></div>').join('');
        const events = (historyPayload.data?.events || []).map((entry) => '<div class="border-bottom py-2"><div class="fw-semibold">वापसी पोस्ट की गई</div><div class="text-secondary small">' + date(entry.return_date) + ' · ' + detailValue(entry.actor?.name || entry.created_by?.name || '—') + '</div><div class="small">' + detailValue(entry.reason || 'कारण दर्ज नहीं है') + '</div></div>').join('');
        body.innerHTML = '<div class="financial-sale-details">' +
            '<section class="border rounded p-3 mb-3"><div class="d-flex flex-wrap justify-content-between gap-2"><div><div class="text-secondary small">वापसी क्रमांक</div><h3 class="h4 mb-1">' + detailValue(detailPayload.data?.return_number) + '</h3><div class="text-secondary small">बिक्री ' + detailValue(detailPayload.data?.sale?.number) + ' · ' + date(detailPayload.data?.return_date) + '</div></div><span class="badge bg-success-subtle text-success align-self-start">' + detailValue(detailPayload.data?.status) + '</span></div><div class="row g-3 mt-2"><div class="col-4"><div class="text-secondary small">कुल वापसी</div><strong>' + money(detailPayload.data?.return_amount) + '</strong></div><div class="col-4"><div class="text-secondary small">नकद रिफंड</div><strong>' + money(detailPayload.data?.cash_refund_amount) + '</strong></div><div class="col-4"><div class="text-secondary small">उधारी समायोजन</div><strong>' + money(detailPayload.data?.credit_adjustment_amount) + '</strong></div></div></section>' +
            '<section class="mb-3"><h3 class="h5">वापस किए गए उत्पाद और बैच</h3>' + (itemRows || '<p class="text-secondary">उत्पाद विवरण उपलब्ध नहीं है।</p>') + '</section>' +
            '<section class="mb-3"><h3 class="h5">सेटलमेंट</h3><div class="d-md-none">' + (settlementCards || '<p class="text-secondary">कोई सेटलमेंट नहीं</p>') + '</div><div class="kk-data-table-wrap d-none d-md-block"><table class="table table-sm financial-table"><thead><tr><th>प्रकार</th><th class="text-end">राशि</th></tr></thead><tbody>' + (settlements || '<tr><td colspan="2">कोई सेटलमेंट नहीं</td></tr>') + '</tbody></table></div></section>' +
            (refundEntries.length ? '<section class="mb-3"><h3 class="h5">रिफंड आवंटन</h3><div class="d-md-none">' + refundCards + '</div><div class="kk-data-table-wrap d-none d-md-block"><table class="table table-sm financial-table"><thead><tr><th>जमा क्रमांक</th><th>तारीख</th><th>प्रकार</th><th class="text-end">राशि</th></tr></thead><tbody>' + refunds + '</tbody></table></div></section>' : '') +
            '<section><h3 class="h5">पोस्टिंग इतिहास</h3>' + (events || '<p class="text-secondary">इतिहास उपलब्ध नहीं है।</p>') + '</section></div>';
    } catch (error) {
        body.innerHTML = '<div class="alert alert-danger" role="alert">' + esc(error.message || 'वापसी का विवरण लोड नहीं हो सका।') + '</div><button type="button" class="btn btn-outline-secondary" data-customer-return-detail-retry="' + esc(returnId) + '">फिर प्रयास करें</button>';
    }
};
const openCustomerReturn = async (saleId) => {
    const drawerRoot = getDrawerRoot();
    if (!drawerRoot) return;
    const body = drawerRoot.querySelector('.kk-drawer-body');
    const submit = drawerRoot.querySelector('[data-financial-drawer-submit]');
    if (submit) {
        submit.hidden = false;
        submit.disabled = true;
        submit.setAttribute('form', 'customer-return-form');
        submit.innerHTML = 'वापसी पोस्ट करें <i class="ti ti-arrow-back-up ms-1" aria-hidden="true"></i>';
    }
    body.innerHTML = '<div class="text-secondary" role="status">वापसी योग्य मात्रा लोड हो रही है…</div>';
    drawerRoot.dispatchEvent(new CustomEvent('kk-drawer:open', { bubbles: true, detail: { title: 'ग्राहक वापसी दर्ज करें', width: 'wide' } }));
    try {
        const eligibility = (await request('/sales/' + encodeURIComponent(saleId) + '/return-eligibility')).data || {};
        if (!eligibility.return_enabled) {
            if (submit) submit.hidden = true;
            body.innerHTML = '<div class="alert alert-warning" role="status">' + esc(eligibility.disabled_reason || 'इस बिक्री में वापसी योग्य उत्पाद उपलब्ध नहीं हैं।') + '</div>';
            return;
        }
        const today = config.today;
        const batchRows = (eligibility.items || []).map((item) => {
            const batches = (item.batches || []).map((batch) => {
                const expired = batch.expiry_date && batch.expiry_date < today;
                return '<div class="row g-2 align-items-end border-top py-2 financial-return-batch" data-return-batch-row data-sale-item-id="' + esc(item.sale_item_id) + '" data-expiry-date="' + esc(batch.expiry_date || '') + '">' +
                    '<div class="col-12 col-md-4"><div class="fw-semibold">' + esc(item.product_name) + '</div><div class="text-secondary small">बैच #' + esc(batch.batch_id) + ' · उपलब्ध ' + esc(batch.quantity) + ' ' + esc(item.unit_name) + (batch.expiry_date ? ' · समाप्ति ' + date(batch.expiry_date) : '') + '</div></div>' +
                    '<div class="col-5 col-md-3"><label class="form-label">वापसी मात्रा</label><input class="form-control" type="number" min="0" max="' + esc(batch.quantity) + '" step="0.001" value="0" data-return-quantity data-batch-id="' + esc(batch.batch_id) + '" data-max-quantity="' + esc(batch.quantity) + '"></div>' +
                    '<div class="col-7 col-md-5"><label class="form-label">माल की स्थिति</label><select class="form-select" data-return-disposition><option value="' + (expired ? 'EXPIRED' : 'SALEABLE') + '">' + (expired ? 'समाप्त (Expired)' : 'बिक्री योग्य') + '</option>' +
                    (expired ? '' : '<option value="DAMAGED">खराब (Damaged)</option>') + '</select></div></div>';
            }).join('');
            return batches ? '<section class="border rounded p-3 mb-3 financial-return-product"><div class="d-flex justify-content-between gap-2"><strong>' + esc(item.product_name) + '</strong><span class="text-secondary small">अधिकतम वापसी ' + esc(item.returnable_quantity) + ' ' + esc(item.unit_name) + '</span></div>' + batches + '</section>' : '';
        }).join('');
        body.innerHTML = '<form id="customer-return-form" class="financial-form-grid financial-return-form" data-sale-id="' + esc(saleId) + '">' +
            '<div class="alert alert-info financial-form-wide mb-0 financial-return-overview">बिक्री ' + esc(eligibility.sale_number) + ' · ' + date(eligibility.sale_date) + '<br>शेष वापसी राशि: <strong>' + money(eligibility.remaining_return_amount) + '</strong><br>नकद रिफंड सीमा: ' + money(eligibility.cash_refund_available) + ' · उधारी समायोजन सीमा: ' + money(eligibility.credit_adjustment_available) + '</div>' +
            '<div class="financial-form-wide"><h3 class="h4">वापस किए जा रहे उत्पाद</h3>' + (batchRows || '<p class="text-secondary">कोई वापसी योग्य बैच उपलब्ध नहीं है।</p>') + '</div>' +
            '<div><label class="form-label" for="return-date">वापसी तारीख</label><input class="form-control" id="return-date" name="return_date" type="date" min="' + esc(eligibility.sale_date) + '" max="' + esc(today) + '" value="' + esc(today) + '" required></div>' +
            '<div><label class="form-label" for="return-amount">कुल वापसी राशि (₹)</label><input class="form-control" id="return-amount" name="return_amount" type="number" min="0" max="' + esc(eligibility.remaining_return_amount) + '" step="0.01" value="0.00" required></div>' +
            '<div><label class="form-label" for="return-cash">नकद रिफंड (₹)</label><input class="form-control" id="return-cash" name="cash_refund_amount" type="number" min="0" max="' + esc(eligibility.cash_refund_available) + '" step="0.01" value="0.00" required></div>' +
            '<div><label class="form-label" for="return-credit">उधारी समायोजन (₹)</label><input class="form-control" id="return-credit" name="credit_adjustment_amount" type="number" min="0" max="' + esc(eligibility.credit_adjustment_available) + '" step="0.01" value="0.00" required></div>' +
            '<div class="financial-form-wide"><label class="form-label" for="return-reason">वापसी का कारण (वैकल्पिक)</label><textarea class="form-control" id="return-reason" name="reason" maxlength="500" rows="2"></textarea></div>' +
            '<div class="financial-form-wide text-secondary small">कुल वापसी राशि = नकद रिफंड + उधारी समायोजन। केवल Inventory Return के लिए राशि ₹0 भी रख सकते हैं।</div>' +
            '</form>';
        if (submit) submit.disabled = false;
    } catch (error) {
        if (submit) submit.hidden = true;
        body.innerHTML = '<div class="alert alert-danger" role="alert">' + esc(error.message || 'वापसी विवरण लोड नहीं हो सका।') + '</div>';
    }
};
document.addEventListener('click', (event) => {
    const detailButton = event.target.closest('[data-customer-return-detail], [data-customer-return-detail-retry]');
    if (detailButton) {
        openCustomerReturnDetails(detailButton.dataset.customerReturnDetail || detailButton.dataset.customerReturnDetailRetry);
        return;
    }
    const button = event.target.closest('[data-customer-return-open]');
    if (button) openCustomerReturn(button.dataset.customerReturnOpen);
});
document.addEventListener('change', (event) => {
    if (event.target.id !== 'return-date') return;
    const selectedDate = event.target.value;
    const form = event.target.closest('#customer-return-form');
    form?.querySelectorAll('[data-return-batch-row]').forEach((row) => {
        const expiryDate = row.dataset.expiryDate;
        const expired = Boolean(expiryDate && expiryDate < selectedDate);
        const select = row.querySelector('[data-return-disposition]');
        if (!select) return;
        select.innerHTML = expired
            ? '<option value="EXPIRED">समाप्त (Expired)</option>'
            : '<option value="SALEABLE">बिक्री योग्य</option><option value="DAMAGED">खराब (Damaged)</option>';
    });
});
document.addEventListener('submit', async (event) => {
    const form = event.target.closest('#customer-return-form');
    if (!form) return;
    event.preventDefault();
    const lines = new Map();
    form.querySelectorAll('[data-return-batch-row]').forEach((row) => {
        const quantityField = row.querySelector('[data-return-quantity]');
        const quantity = String(quantityField?.value || '0');
        if (Number(quantity) <= 0) return;
        const saleItemId = row.dataset.saleItemId;
        const line = lines.get(saleItemId) || { sale_item_id: Number(saleItemId), quantity: 0, dispositions: [] };
        const numeric = Number(quantity);
        line.quantity = Math.round((line.quantity + numeric) * 1000) / 1000;
        line.dispositions.push({
            batch_id: Number(quantityField.dataset.batchId),
            disposition: row.querySelector('[data-return-disposition]').value,
            quantity,
        });
        lines.set(saleItemId, line);
    });
    if (!lines.size) return showMessage('कम से कम एक उत्पाद की वापसी मात्रा दर्ज करें।', 'error');
    const data = Object.fromEntries(new FormData(form).entries());
    data.items = [...lines.values()].map((line) => ({ ...line, quantity: line.quantity.toFixed(3) }));
    if (!await window.KKConfirm.confirm({title:'ग्राहक वापसी पोस्ट करें?',message:'पोस्ट होने के बाद ग्राहक वापसी को बदला या हटाया नहीं जा सकेगा। उत्पाद और वापसी मात्रा जाँच लें।',confirmLabel:'वापसी पोस्ट करें',variant:'danger'})) return;
    const submit = getDrawerRoot()?.querySelector('[data-financial-drawer-submit]');
    if (submit) submit.disabled = true;
    try {
        const result = await request('/sales/' + encodeURIComponent(form.dataset.saleId) + '/returns', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Idempotency-Key': crypto.randomUUID() },
            body: JSON.stringify(data),
        });
        showMessage('ग्राहक वापसी ' + (result.data?.return_number || '') + ' सफलतापूर्वक पोस्ट हो गई।');
        await openSaleDetails(form.dataset.saleId);
    } catch (error) {
        showMessage(error.message || 'ग्राहक वापसी पोस्ट नहीं हो सकी।', 'error');
        if (submit) submit.disabled = false;
    }
});
const openSaleDetails = async (saleId) => {
    const drawerRoot = getDrawerRoot();
    if (!drawerRoot) return;
    const body = drawerRoot.querySelector('.kk-drawer-body');
    const submit = drawerRoot.querySelector('[data-financial-drawer-submit]');
    if (submit) submit.hidden = true;
    body.innerHTML = '<div class="d-flex align-items-center gap-2 text-secondary" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> बिक्री विवरण लोड हो रहा है…</div>';
    drawerRoot.dispatchEvent(new CustomEvent('kk-drawer:open', { bubbles: true, detail: { title: 'बिक्री विवरण', width: 'wide' } }));
    try {
        const payload = await request('/sales/' + encodeURIComponent(saleId));
        let returnEligibility = null;
        if (['owner', 'manager'].includes(config.role)) {
            try { returnEligibility = (await request('/sales/' + encodeURIComponent(saleId) + '/return-eligibility')).data || null; }
            catch (error) { if (!/403|404/.test(error.message || '')) throw error; }
        }
        body.innerHTML = renderSaleDetails(payload.data || {}, returnEligibility);
    } catch (error) {
        body.innerHTML = '<div class="alert alert-danger" role="alert">' + esc(error.message || 'बिक्री विवरण लोड नहीं हो सका।') + '</div><button type="button" class="btn btn-outline-secondary" data-sale-details-retry>फिर प्रयास करें</button>';
        body.querySelector('[data-sale-details-retry]')?.addEventListener('click', () => openSaleDetails(saleId));
    }
};
const openSaleRevision = async (saleId) => {
    try {
        const payload = await request('/sales/' + encodeURIComponent(saleId));
        const sale = payload.data || {};
        const allItems = sale.items || [];
        const latestRevision = allItems.reduce((max, item) => Math.max(max, Number(item.revision_number || 0)), 0);
        const items = allItems.filter((item) => Number(item.revision_number || 0) === latestRevision);
        openDrawer('revise-sale', {
            id: sale.id,
            description: sale.description,
            amount: sale.amount,
            items,
        });
    } catch (error) {
        showMessage(error.message || 'बिक्री विवरण लोड नहीं हो सका।', 'error');
    }
};
const openDrawer = (kind, data = {}) => {
    const drawerRoot = getDrawerRoot();
    if (!drawerRoot) return;
    const body = drawerRoot.querySelector('.kk-drawer-body');
    const title = kind === 'sale' ? 'नई बिक्री' : kind === 'payment' ? 'नया भुगतान' : kind === 'revise-sale' ? 'बिक्री विवरण संशोधन' : 'भुगतान सुधार';
    const submit = drawerRoot.querySelector('[data-financial-drawer-submit]');
    body.innerHTML = formMarkup(kind, data);
    if (kind === 'sale') {
        saleItemRowIndex = 0;
        const saleForm = body.querySelector('#financial-drawer-form');
        if (saleForm) {
            initializeSaleProductPicker(saleForm);
            initializeSaleCameraScanner(saleForm);
        }
    }
    if (kind === 'revise-sale') {
        const revisionForm = body.querySelector('#financial-drawer-form');
        if (revisionForm) {
            revisionForm.dataset.revisionNextIndex = String((data.items || []).length);
            loadSaleProductCatalog().catch(() => {
                const add = revisionForm.querySelector('[data-revision-add-item]');
                if (add) add.disabled = true;
            });
            initializeSaleCameraScanner(revisionForm, (barcode) => addScannedProductToRevision(barcode, revisionForm));
        }
    }
    if (submit) {
        submit.hidden = false;
        submit.disabled = false;
        submit.setAttribute('form', 'financial-drawer-form');
        submit.textContent = kind === 'correct-payment' ? 'भुगतान reverse करें' : kind === 'revise-sale' ? 'संशोधन सेव करें' : kind === 'sale' ? 'बिक्री पोस्ट करें' : 'भुगतान पोस्ट करें';
        submit.classList.toggle('btn-outline-danger', kind === 'correct-payment');
        submit.classList.toggle('btn-primary', kind !== 'correct-payment');
    }
    drawerRoot.dispatchEvent(new CustomEvent('kk-drawer:open', {
        bubbles: true,
        detail: { title, width: 'wide' },
    }));
};

document.getElementById('financial-create')?.addEventListener('click', () => openDrawer(section === 'sales' ? 'sale' : 'payment'));
document.getElementById('financial-ledger-print')?.addEventListener('click', printCustomerLedger);
document.addEventListener('click', (event) => {
    const trigger = event.target instanceof Element ? event.target.closest('[data-financial-detail-action]') : null;
    if (!trigger) return;
    const id = trigger.dataset.id;
    if (!id) return;
    event.preventDefault();
    if (trigger.dataset.financialDetailAction === 'view-sale') openSaleDetails(id);
    if (trigger.dataset.financialDetailAction === 'view-payment') openPaymentDetails(id);
});

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : event.target?.parentElement;
    const action = target?.closest('#financial-results [data-financial-action]');
    if (action) {
        event.preventDefault();
        dispatchFinancialAction(action.dataset.financialAction, action.dataset, {
            viewSale: openSaleDetails,
            viewPayment: openPaymentDetails,
            reviseSale: (data) => openSaleRevision(data.id),
            correctPayment: (data) => openDrawer('correct-payment', {
                id: data.id,
                customerId: data.customerId,
                paymentNumber: data.paymentNumber,
                paymentAmount: data.paymentAmount,
                customerName: data.customerName,
            }),
        });
        return;
    }

    const pageButton = event.target.closest('#financial-results [data-financial-page]');
    if (!pageButton) return;

    event.preventDefault();
    const requestedPage = Number(pageButton.dataset.financialPage);
    if (!Number.isInteger(requestedPage) || requestedPage < 1 || requestedPage > lastPage || requestedPage === currentPage) return;

    currentPage = requestedPage;
    refresh({ history: 'push' });
}, true);

document.addEventListener('click', (event) => {
    const add = event.target.closest('[data-sale-add-item]');
    const revisionAdd = event.target.closest('[data-revision-add-item]');
    const remove = event.target.closest('[data-sale-remove-item]');
    if (revisionAdd) {
        const form = revisionAdd.closest('#financial-drawer-form');
        const container = form?.querySelector('[data-revision-items]');
        if (form && container) {
            const index = Number(form.dataset.revisionNextIndex || container.querySelectorAll('[data-sale-item-row]').length);
            form.dataset.revisionNextIndex = String(index + 1);
            const row = document.createElement('div');
            row.className = 'row g-2 align-items-end mb-2';
            row.dataset.saleItemRow = '';
            row.innerHTML = '<div class="col-12 col-md-6"><label class="form-label">नया उत्पाद</label><select class="form-select" name="items[' + index + '][product_id]" required data-revision-product>' + saleProductOptions() + '</select></div>' +
                '<div class="col-6 col-md-3"><label class="form-label">मात्रा</label><input class="form-control" type="number" min="0.001" step="0.001" name="items[' + index + '][quantity]" required data-revision-quantity></div>' +
                '<div class="col-6 col-md-3"><button type="button" class="btn btn-outline-danger w-100" data-sale-remove-item>हटाएँ</button></div>';
            container.append(row);
        }
    }
    if (add) {
        const form = add.closest('#financial-drawer-form');
        if (form) {
            add.closest('.financial-form-wide')?.querySelector('[data-sale-empty-note]')?.remove();
            addSaleItemRow(form);
        }
    }
    if (remove) {
        const form = remove.closest('#financial-drawer-form');
        remove.closest('[data-sale-item-row]')?.remove();
        if (form) updateSaleProductTotal(form);
    }
});
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-sale-product]')) {
        const form = event.target.closest('#financial-drawer-form');
        if (form) updateSaleProductTotal(form, true);
    }
});
document.addEventListener('input', (event) => {
    if (event.target.matches('[data-sale-quantity]')) {
        const form = event.target.closest('#financial-drawer-form');
        if (form) updateSaleProductTotal(form, true);
    }
    if (event.target.matches('#financial-drawer-form [name="amount"]')) {
        const form = event.target.closest('#financial-drawer-form');
        if (form && [...form.querySelectorAll('[data-sale-product]')].some((select) => select.value)) {
            const amount = Number(event.target.value);
            const total = Number(centsToMoney(saleRowsTotalCents(form)));
            event.target.setCustomValidity(Number.isFinite(amount) && amount <= total ? '' : 'डिस्काउंट के बाद राशि उत्पादों के कुल मूल्य से अधिक नहीं हो सकती।');
        }
    }
});
root?.addEventListener('click', (event) => {
    const feeToggle = event.target.closest('[data-ledger-fee-toggle]');
    if (feeToggle) {
        const details = root.querySelector('[data-ledger-fee-details="' + feeToggle.dataset.ledgerFeeToggle + '"]');
        if (details) {
            const expanded = feeToggle.getAttribute('aria-expanded') === 'true';
            details.hidden = expanded;
            feeToggle.setAttribute('aria-expanded', String(!expanded));
            const icon = feeToggle.querySelector('.ti');
            if (icon) icon.className = 'ti ' + (expanded ? 'ti-chevron-down' : 'ti-chevron-up') + ' ms-1';
        }
        return;
    }
    if (event.target.closest('[data-financial-retry]')) refresh();
});
root?.addEventListener('change', (event) => {
    const size = event.target.closest('[data-financial-page-size]');
    if (!size) return;
    pageSize = Number(size.value);
    currentPage = 1;
    refresh({ history: 'push' });
});
const applyFilters = () => {
    currentPage = 1;
    refresh({ history: 'replace', skipUnchanged: true });
};
const ledgerFilterDetails = document.getElementById('financial-ledger-filter-details');
if (ledgerFilterDetails) {
    const mobileLedgerFilters = window.matchMedia('(max-width: 767px)');
    const syncLedgerFilterDisclosure = () => {
        ledgerFilterDetails.open = !mobileLedgerFilters.matches;
    };
    syncLedgerFilterDisclosure();
    mobileLedgerFilters.addEventListener?.('change', syncLedgerFilterDisclosure);
}
const financialFilterDetails = document.getElementById('financial-filter-details');
if (financialFilterDetails) {
    const mobileFilters = window.matchMedia('(max-width: 767px)');
    const syncFilterDisclosure = () => {
        financialFilterDetails.open = !mobileFilters.matches;
    };
    syncFilterDisclosure();
    mobileFilters.addEventListener?.('change', syncFilterDisclosure);
}
const summaryToggle = document.getElementById('financial-summary-toggle');
const salesSummary = document.getElementById('financial-summary');
if (summaryToggle && salesSummary) {
    summaryToggle.addEventListener('click', () => {
        const isExpanded = summaryToggle.getAttribute('aria-expanded') === 'true';
        salesSummary.hidden = isExpanded;
        summaryToggle.setAttribute('aria-expanded', String(!isExpanded));
        summaryToggle.querySelector('span').textContent = isExpanded ? (section === 'payments' ? 'जमा रिपोर्ट देखें' : 'रिपोर्ट देखें') : (section === 'payments' ? 'जमा रिपोर्ट छिपाएँ' : 'रिपोर्ट छिपाएँ');
    });
}
if (filtersForm) {
    const search = filtersForm.elements.namedItem('q');
    search?.addEventListener('compositionstart', () => { composing = true; window.clearTimeout(debounceTimer); });
    search?.addEventListener('compositionend', () => { composing = false; applyFilters(); });
    search?.addEventListener('input', () => {
        if (composing) return;
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(applyFilters, 375);
    });
    filtersForm.querySelectorAll('select:not(#financial-period), input[type="date"], input[data-kk-datepicker-ready]').forEach((input) => {
        input.addEventListener('change', applyFilters);
    });
    filtersForm.elements.namedItem('period')?.addEventListener('change', () => {
        updatePeriodDateFields();
        applyFilters();
    });
    filtersForm.addEventListener('submit', (event) => { event.preventDefault(); applyFilters(); });
    filtersForm.querySelector('[data-financial-reset]')?.addEventListener('click', () => {
        filtersForm.reset();
        const period = filtersForm.elements.namedItem('period');
        if (period) period.value = 'last_6_months';
        updatePeriodDateFields();
        const sort = filtersForm.elements.namedItem('sort');
        if (sort) sort.value = 'date_desc';
        currentPage = 1;
        applyFilters();
    });
} else {
    ['from', 'to'].forEach((name) => {
        document.getElementById('financial-' + name)?.addEventListener('change', () => {
            updateLedgerFilterSummary();
            currentPage = 1;
            if (section === 'interest-history') interestHistoryPage = 1;
            refresh({ history: 'replace', skipUnchanged: true });
        });
    });
    document.getElementById('financial-period')?.addEventListener('change', () => {
        updatePeriodDateFields();
        updateLedgerFilterSummary();
        currentPage = 1;
        if (section === 'interest-history') interestHistoryPage = 1;
        refresh({ history: 'replace', skipUnchanged: true });
    });
    const actionFilter = document.getElementById('financial-action');
    actionFilter?.addEventListener('change', () => {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => {
            currentPage = 1;
            refresh({ history: 'replace', skipUnchanged: true });
        }, 375);
    });
}
if (section !== 'audit') document.getElementById('financial-refresh')?.addEventListener('click', () => refresh());
document.getElementById('interest-history-customer')?.addEventListener('change', () => { interestHistoryPage = 1; refresh(); });
document.getElementById('interest-history-refresh')?.addEventListener('click', () => { interestHistoryPage = 1; refresh(); });
(document.getElementById('interest-history-results') || (section === 'interest-history' ? root : null))?.addEventListener('change', (event) => {
    const pageSize = event.target.closest('[data-interest-page-size]');
    if (!pageSize) return;
    interestHistoryPageSize = Number(pageSize.value);
    interestHistoryPage = 1;
    refresh();
});
(document.getElementById('interest-history-results') || (section === 'interest-history' ? root : null))?.addEventListener('click', (event) => {
    const page = event.target.closest('[data-interest-page]');
    if (page && !page.disabled) {
        interestHistoryPage = Number(page.dataset.interestPage);
        refresh();
        return;
    }
    const run = event.target.closest('[data-interest-run]');
    if (run) loadInterestRunDetail(run.dataset.interestRun);
});
document.getElementById('financial-customer')?.addEventListener('change', () => { updateLedgerFilterSummary(); currentPage = 1; refresh({ history: 'replace' }); });
window.addEventListener('popstate', () => { readUrlState(); refresh(); });
window.addEventListener('kk-drawer:success', () => refresh());

const openInterestDrawer = (drawerId, title) => {
    const drawer = document.getElementById(drawerId)?.closest('.kk-drawer-root');
    if (!drawer) return;
    drawer.dispatchEvent(new CustomEvent('kk-drawer:open', {
        bubbles: true,
        detail: { title },
    }));
};
document.getElementById('open-shop-policy-drawer')?.addEventListener('click', () => {
    const form = document.getElementById('shop-policy-form');
    form?.reset();
    const defaults = currentShopPolicy || {
        monthly_rate_percent: '0.00000000',
        grace_days: 30,
        capitalization_enabled: false,
        payment_waterfall: 'PRINCIPAL_FIRST',
        annual_settlement_month_1: 3,
        annual_settlement_day_1: 30,
        annual_settlement_month_2: 10,
        annual_settlement_day_2: 30,
    };
    if (form) {
        [
            'monthly_rate_percent',
            'grace_days',
            'capitalization_enabled',
            'payment_waterfall',
            'annual_settlement_month_1',
            'annual_settlement_day_1',
            'annual_settlement_month_2',
            'annual_settlement_day_2',
        ].forEach((name) => {
            const field = form.elements.namedItem(name);
            const value = defaults[name];
            if (field && value !== null && value !== undefined) field.value = String(value);
        });
        const capitalization = form.elements.namedItem('capitalization_enabled');
        if (capitalization) capitalization.value = defaults.capitalization_enabled ? '1' : '0';
    }
    openInterestDrawer('shop-interest-policy-drawer', currentShopPolicy ? 'दुकान की लेट फीस नीति बदलें' : 'दुकान की पहली लेट फीस नीति बनाएँ');
});
document.getElementById('open-customer-policy-drawer')?.addEventListener('click', () => {
    const button = document.getElementById('open-customer-policy-drawer');
    if (button?.disabled) return;
    const form = document.getElementById('customer-policy-form');
    if (form) {
        form.reset();
        form.action = api + '/customers/0/interest-policy';
    }
    const history = document.getElementById('customer-policy-history');
    if (history) history.innerHTML = '';
    openInterestDrawer('customer-interest-override-drawer', 'ग्राहक की विशेष लेट फीस दर');
});
document.getElementById('interest-customer')?.addEventListener('change', async (event) => {
    const id = event.target.value;
    const form = document.getElementById('customer-policy-form');
    if (form && id) form.action = api + '/customers/' + encodeURIComponent(id) + '/interest-policy';
    const target = document.getElementById('customer-policy-history');
    if (!id || !target) { if (target) target.innerHTML = ''; return; }
    target.innerHTML = '<div class="text-secondary small">Overrides लोड हो रहे हैं…</div>';
    try {
        const payload = await request('/customers/' + id + '/interest-policy');
        const versions = payload.data || [];
        target.innerHTML = versions.length
            ? '<h3 class="h4 mb-3">इस ग्राहक की विशेष दर का इतिहास</h3><div class="interest-override-history-list">' +
                versions.map((version) => '<article class="interest-override-history-card"><div><span>संस्करण</span><strong>#' + esc(version.version_number) + '</strong></div><div><span>लागू होने की तारीख</span><strong>' + date(version.effective_from) + '</strong></div><div><span>समाप्ति की तारीख</span><strong>' + date(version.effective_to) + '</strong></div><div><span>मासिक दर</span><strong>' + esc(version.monthly_rate_percent ?? 'दुकान की सामान्य दर') + '</strong></div><div><span>मूलधन में जोड़ना</span><strong>' + (version.capitalization_enabled === null ? 'दुकान की सामान्य नीति' : (version.capitalization_enabled ? 'चालू' : 'बंद')) + '</strong></div></article>').join('') +
                '</div>'
            : '<p class="text-secondary small mb-0">इस ग्राहक पर कोई विशेष दर नहीं है। दुकान की सामान्य नीति लागू है।</p>';
    } catch (error) { target.textContent = error.message; }
});
document.getElementById('projection-repair-form')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const id = document.getElementById('financial-customer')?.value;
    const submit = form.querySelector('[type="submit"]');
    const repairFeedback = document.getElementById('projection-repair-feedback');
    if (!id) return showMessage('पहले ग्राहक चुनें।', 'error');
    if (!reconciliationReport || reconciliationReport.consistent) return showMessage('इस खाते में सुधार की जरूरत नहीं है।', 'error');
    if (!form.reportValidity()) return;
    if (!await window.KKConfirm.confirm({title:'खाते का शेष दोबारा बनाएँ?',message:'खाते के शेष का projection दोबारा बनेगा। सुधार से पहले और बाद का परिणाम लेखा-जाँच अभिलेख में दर्ज होगा। आगे बढ़ने से पहले अंतर की जाँच कर लें।',confirmLabel:'खाते में सुधार करें',variant:'danger'})) return;
    const originalLabel = submit?.textContent;
    if (submit) { submit.disabled = true; submit.textContent = 'सुधार हो रहा है…'; }
    if (repairFeedback) repairFeedback.textContent = '';
    try {
        const data = Object.fromEntries(new FormData(form).entries());
        const result = await request('/reconciliation/customers/' + encodeURIComponent(id) + '/repair', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) });
        form.reset();
        showMessage(result.data.consistent ? 'सुधार पूरा हुआ। अब खाते का मिलान सही है।' : 'सुधार के बाद भी अंतर मौजूद है।', result.data.consistent ? 'success' : 'error');
        await refresh();
    } catch (error) {
        if (repairFeedback) repairFeedback.innerHTML = '<div class="alert alert-danger mb-0" role="alert">' + esc(error.message || 'खाते के शेष में सुधार नहीं हो सका।') + '</div>';
        showMessage(error.message || 'सुधार नहीं हो सका।', 'error');
    } finally {
        if (submit) { submit.disabled = false; submit.textContent = originalLabel || 'खाते के शेष में सुधार करें'; }
    }
});

if (root) {
    (async () => {
    try {
        readUrlState();
        if (['sales', 'payments', 'ledger', 'reconciliation', 'interest', 'interest-history'].includes(section)) await loadCustomers();
        await refresh();
    } catch (error) {
        root.innerHTML = '<div class="empty-state"><h3>Workspace शुरू नहीं हो सका</h3><p>' + esc(error.message) + '</p></div>';
    }
    })();
}
