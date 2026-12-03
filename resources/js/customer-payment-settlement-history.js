export function groupCustomerLedgerRows(rows, openingBalance = '0.00') {
    const sections = [];
    let current = {
        openingBalance: String(openingBalance),
        closingBalance: String(openingBalance),
        rows: [],
        payment: null,
    };

    for (const row of rows) {
        current.rows.push(row);
        current.closingBalance = String(row.total_balance ?? current.closingBalance);

        if (row.entry_kind === 'PAYMENT' && row.payment_type !== 'SALE_DAY_AUTO') {
            current.payment = row;
            sections.push(current);
            current = {
                openingBalance: String(row.total_balance ?? current.closingBalance),
                closingBalance: String(row.total_balance ?? current.closingBalance),
                rows: [],
                payment: null,
            };
        }
    }

    if (current.rows.length || sections.length === 0 || sections.at(-1)?.payment) {
        sections.push(current);
    }

    return sections;
}

const money = (value) => new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    minimumFractionDigits: 2,
}).format(Number(value || 0));

const date = (value) => {
    if (!value) return '—';
    const [year, month, day] = value.split('-').map(Number);
    return new Date(year, month - 1, day).toLocaleDateString('en-IN');
};

function rowTitle(row) {
    switch (row.entry_kind) {
        case 'SALE':
            return ['उधार बिक्री', row.sale_number].filter(Boolean).join(' · ');
        case 'INTEREST':
            return row.sale_count > 0 ? 'लेट फीस (' + row.sale_count + ' बिक्री)' : 'लेट फीस';
        case 'CAPITALIZATION':
            return 'लेट फीस का मूलधन में समायोजन';
        case 'PAYMENT':
            return ['भुगतान प्राप्त', row.payment_number].filter(Boolean).join(' · ');
        case 'PAYMENT_REVERSAL':
            return ['भुगतान रिवर्सल', row.payment_number].filter(Boolean).join(' · ');
        default:
            return String(row.entry_kind || 'खाता प्रविष्टि').replaceAll('_', ' ').toLocaleLowerCase('hi-IN');
    }
}

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function renderSection(section, index, target) {
    const card = element('section', 'content-card form-card mb-4');
    const heading = element('div', 'd-flex flex-wrap justify-content-between align-items-start gap-2 mb-3');
    const titleWrap = element('div');
    titleWrap.append(
        element('h2', 'h3 mb-1', 'हिसाब-खंड ' + (index + 1)),
        element('p', 'text-secondary small mb-0', 'पुराना बाकी: ' + money(section.openingBalance)),
    );
    heading.append(titleWrap);

    if (section.payment) {
        heading.append(element('span', 'badge bg-success-lt', 'भुगतान पर हिसाब बंद'));
    } else {
        heading.append(element('span', 'badge bg-primary-lt', 'वर्तमान हिसाब-खंड'));
    }
    card.append(heading);

    if (!section.rows.length) {
        card.append(element('p', 'text-secondary mb-3', 'अभी इस खंड में कोई नई प्रविष्टि नहीं है।'));
    } else {
        const responsive = element('div', 'table-responsive');
        const table = element('table', 'table table-vcenter table-hover');
        const thead = document.createElement('thead');
        const header = document.createElement('tr');
        ['तारीख', 'विवरण', 'डेबिट', 'जमा', 'बाकी'].forEach((label) => header.append(element('th', '', label)));
        thead.append(header);
        const tbody = document.createElement('tbody');

        section.rows.forEach((row) => {
            const tr = document.createElement('tr');
            if (row === section.payment) tr.className = 'table-success';
            tr.append(
                element('td', 'text-nowrap', date(row.effective_date)),
                element('td', '', rowTitle(row)),
                element('td', 'text-nowrap text-end', Number(row.debit || 0) ? money(row.debit) : '—'),
                element('td', 'text-nowrap text-end', Number(row.credit || 0) ? money(row.credit) : '—'),
                element('td', 'text-nowrap text-end fw-semibold', money(row.total_balance)),
            );
            tbody.append(tr);
        });

        table.append(thead, tbody);
        responsive.append(table);
        card.append(responsive);
    }

    const footer = element('div', 'border-top pt-3 d-flex justify-content-between align-items-center gap-2');
    footer.append(
        element('span', 'text-secondary small', section.payment ? 'भुगतान के बाद बाकी' : 'वर्तमान बाकी'),
        element('strong', 'fs-3', money(section.closingBalance)),
    );
    card.append(footer);
    target.append(card);
}

export async function initialiseCustomerSettlementHistory(root = document.querySelector('[data-customer-settlement-history]')) {
    if (!root) return;

    const status = root.querySelector('[data-settlement-status]');
    const results = root.querySelector('[data-settlement-sections]');
    const endpoint = root.dataset.ledgerUrl;

    if (!endpoint || !status || !results) return;

    status.textContent = 'ग्राहक का पुराना हिसाब लोड हो रहा है…';

    try {
        const rows = [];
        let page = 1;
        let lastPage = 1;
        let openingBalance = '0.00';

        do {
            const url = new URL(endpoint, window.location.origin);
            url.searchParams.set('per_page', '100');
            url.searchParams.set('page', String(page));

            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const payload = await response.json().catch(() => ({}));

            if (!response.ok || !Array.isArray(payload.data) || !payload.meta) {
                throw new Error(payload.message || 'ग्राहक का हिसाब लोड नहीं हो सका।');
            }

            if (page === 1) openingBalance = payload.meta.opening_balance?.total ?? '0.00';
            rows.push(...payload.data);
            lastPage = Number(payload.meta.last_page || 1);
            page += 1;
        } while (page <= lastPage);

        const sections = groupCustomerLedgerRows(rows, openingBalance);
        results.replaceChildren();
        sections.forEach((section, index) => renderSection(section, index, results));
        status.textContent = rows.length
            ? 'कुल ' + rows.length + ' ledger प्रविष्टियाँ, भुगतान के अनुसार ' + sections.length + ' हिसाब-खंड।'
            : 'अभी इस ग्राहक का कोई बिक्री या भुगतान इतिहास उपलब्ध नहीं है।';
    } catch (error) {
        status.textContent = error.message || 'ग्राहक का हिसाब लोड नहीं हो सका। पेज रीफ़्रेश करके दोबारा प्रयास करें।';
        status.classList.add('text-danger');
    }
}

initialiseCustomerSettlementHistory();
