import { fetchAllReportPages } from './financial-report-print.js';

const definitions = {
    outstanding: {
        title: 'ग्राहक बकाया रिपोर्ट',
        columns: ['ग्राहक', 'स्थिति', 'मूलधन', 'लेट फीस', 'कुल'],
        values: (row) => [row.name_hi || row.name_original || row.name_en, row.deleted_at ? 'हटाया गया' : ({ active: 'सक्रिय', inactive: 'निष्क्रिय' }[row.status] || row.status), row.principal, row.interest, row.total],
    },
    sales: {
        title: 'बिक्री रजिस्टर',
        columns: ['बिक्री नंबर', 'तारीख', 'ग्राहक', 'स्थिति', 'बिक्री राशि', 'जमा राशि', 'बाकी राशि'],
        values: (row) => [row.sale_number, row.sale_date, row.customer_name_hi || row.customer_name || row.customer_name_en, ({ UNPAID: 'उधार', PARTIALLY_PAID: 'आंशिक जमा', PAID: 'जमा पूर्ण' }[row.payment_status] || row.payment_status), row.amount, row.collected_amount, row.remaining_amount],
    },
    payments: {
        title: 'जमा रजिस्टर',
        columns: ['जमा नंबर', 'तारीख', 'ग्राहक', 'प्रकार', 'माध्यम', 'राशि', 'संदर्भ नंबर', 'विवरण', 'संबंधित जमा'],
        values: (row) => {
            const reversalDetails = row.reversal_payment_number
                ? 'जमा वापसी: ' + row.reversal_payment_number + ' · तारीख: ' + row.reversal_payment_date +
                    ' · राशि: ' + row.reversal_amount + ' · कारण: ' + (row.reversal_description || '—')
                : '';
            const relatedPayment = [
                reversalDetails,
                row.replacement_for_payment_number ? 'पुरानी जमा: ' + row.replacement_for_payment_number : '',
            ].filter(Boolean).join(' · ') || '—';
            const typeLabel = row.replacement_for_payment_number ? 'बदली गई जमा' : ({ NORMAL: 'सामान्य जमा', SALE_DAY_AUTO: 'बिक्री के दिन स्वतः जमा' }[row.payment_type] || row.payment_type);
            return [row.payment_number, row.payment_date, row.customer_name_hi || row.customer_name || row.customer_name_en,
                row.reversal_payment_number ? typeLabel + ' · वापस' : typeLabel,
                ({ CASH: 'नकद', UPI: 'यूपीआई', BANK: 'बैंक', CHEQUE: 'चेक' }[row.payment_method] || row.payment_method),
                row.amount, row.reference_number, row.description, relatedPayment];
        },
    },
    interest: {
        title: 'लेट फीस रिपोर्ट',
        columns: ['ग्राहक', 'बिक्री', 'कारण', 'गणना', 'अंतिम तिथि (शामिल नहीं)', 'अवधि प्रारंभ', 'अवधि समाप्ति (शामिल नहीं)', 'दिन', 'छूट अवधि (दिन)', 'दर %', 'मूलधन आधार', 'बिना पूर्णांक की राशि लेट फीस', 'दर्ज राशि लेट फीस', 'मूलधन में जोड़ा गया', 'दुकान नीति संस्करण', 'ग्राहक नीति संस्करण', 'खाता-बही क्रमांक'],
        values: (row) => [
            row.customer_name_hi || row.customer_name || row.customer_name_en, row.sale_number, (row.trigger_type === 'CUSTOMER_PAYMENT' ? 'जमा मिलने पर' : 'वार्षिक हिसाब'),
            ({ COMPLETED: 'पूर्ण', PENDING: 'लंबित', FAILED: 'विफल' }[row.run_status] || row.run_status), row.cutoff_date_exclusive, row.interval_start_date, row.interval_end_date_exclusive,
            row.actual_days, row.grace_days_applied, row.monthly_rate_percent, row.eligible_principal_basis,
            row.unrounded_interest, row.posted_interest, row.capitalization_enabled, row.shop_policy_version_id,
            row.customer_policy_version_id, row.ledger_entry_id,
        ],
    },
};

const salesSummaryLabels = {
    sale_count: 'कुल बिक्री (संख्या)',
    gross_sales: 'कुल बिक्री राशि',
    collected_amount: 'जमा राशि',
    remaining_amount: 'बाकी राशि',
    paid_sales_amount: 'जमा पूर्ण बिक्री',
    partially_paid_sales_amount: 'आंशिक जमा बिक्री',
    unpaid_sales_amount: 'उधार बिक्री',
};

const paymentSummaryLabels = {
    gross_receipts: 'कुल उधारी प्राप्त',
    reversals: 'पेमेंट रीवर्सल राशि',
    reversal_count: 'रीवर्सल (संख्या)',
    net_collection: 'कुल शुद्ध उधारी प्राप्त',
    replacement_count: 'बदली गई जमा (संख्या)',
    auto_settlements: 'बिक्री के नगद जमा',
};

const csvCell = (value) => {
    let text = String(value ?? '');
    const numeric = /^-?(?:0|[1-9]\d*)(?:\.\d+)?$/.test(text);
    const formulaLike = /^[\s\u0000-\u001F]*[=+@-]/.test(text);
    if (!numeric && formulaLike) text = "'" + text;
    return '"' + text.replace(/"/g, '""') + '"';
};

export const buildFinancialReportCsv = ({ report, rows, summary, filters, shopName = 'Kisan Khata', generatedAt = new Date() }) => {
    const definition = definitions[report];
    if (!definition) throw new Error('चुनी गई रिपोर्ट export के लिए उपलब्ध नहीं है।');

    const records = [
        ['दुकान', shopName],
        ['रिपोर्ट', definition.title],
        ['तैयार किया गया', generatedAt.toISOString()],
        ['कुल रिकॉर्ड', rows.length],
        ...Object.entries(filters || {}).map(([key, value]) => ['फ़िल्टर: ' + key, value]),
        ...(report === 'payments'
            ? ['gross_receipts', 'reversals', 'reversal_count', 'net_collection', 'replacement_count', 'auto_settlements']
                .filter((key) => Object.hasOwn(summary || {}, key))
                .map((key) => ['सारांश: ' + paymentSummaryLabels[key], summary[key]])
            : Object.entries(summary || {}).map(([key, value]) => [
                'सारांश: ' + (report === 'sales' ? salesSummaryLabels[key] : key.replace(/interest/gi, 'लेट फीस')),
                value,
            ])),
        ...(report === 'sales' ? [['जानकारी', 'जमा राशि बिक्री के मूलधन में समायोजित जमा है। बाकी राशि में लेट फीस शामिल नहीं है; लेट फीस सहित कुल बकाया देखने के लिए ग्राहक बकाया रिपोर्ट देखें।']] : []),
        ...(report === 'payments' ? [['जानकारी', 'कुल उधारी प्राप्त में सामान्य जमा और बदली गई जमा से मिली नई रकम दोनों शामिल हैं। इसमें से जमा वापसी घटाने पर कुल शुद्ध उधारी प्राप्त होती है। बिक्री के साथ जमा इससे अलग दिखाई जाती है।']] : []),
        [],
        definition.columns,
        ...rows.map(definition.values),
    ];

    return '\uFEFF' + records.map((record) => record.map(csvCell).join(',')).join('\r\n') + '\r\n';
};

const readFilters = (report) => {
    const value = (id) => document.getElementById(id)?.value?.trim() || '';
    const filters = report === 'outstanding'
        ? { as_of: value('report-as-of') }
        : { from: value('report-from'), to: value('report-to') };

    filters.customer_id = value('report-customer');
    filters.village_code = value('report-village');
    if (report !== 'outstanding') filters.q = value('report-search');
    if (report === 'sales') filters.payment_status = value('report-status');
    if (report === 'payments') {
        filters.payment_method = value('report-method');
        filters.payment_type = value('report-payment-type');
    }

    return Object.fromEntries(Object.entries(filters).filter(([, item]) => item !== ''));
};

const filterLabels = (filters) => {
    const labels = { ...filters };
    const customer = document.getElementById('report-customer');
    if (filters.customer_id && customer?.selectedOptions?.[0]) labels.customer = customer.selectedOptions[0].textContent.trim();
    const village = document.getElementById('report-village');
    if (filters.village_code && village?.selectedOptions?.[0]) labels.village = village.selectedOptions[0].textContent.trim();
    delete labels.customer_id;
    delete labels.village_code;
    return labels;
};

const filenameDate = (date) => date.toISOString().slice(0, 10);

export const initialiseFinancialReportExport = () => {
    const button = document.getElementById('report-export');
    if (!button) return;

    button.addEventListener('click', async () => {
        const report = document.getElementById('report-type').value;
        const filters = readFilters(report);
        const feedback = document.getElementById('report-feedback');
        button.disabled = true;

        try {
            if (report === 'outstanding' && !filters.as_of) throw new Error('कृपया As-of तारीख चुनें।');
            if (report === 'interest' && button.dataset.userRole !== 'owner') throw new Error('लेट फीस रिपोर्ट केवल दुकान मालिक के लिए उपलब्ध है।');

            const { rows, summary } = await fetchAllReportPages((url) => fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            }), button.dataset.api + '/' + report, filters);

            const csv = buildFinancialReportCsv({
                report, rows, summary, filters: filterLabels(filters),
                shopName: button.dataset.shopName || 'Kisan Khata',
            });
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            const filenameReport = report === 'interest' ? 'late-fee' : report;
            link.download = 'kisan-khata-' + filenameReport + '-' + filenameDate(new Date()) + '.csv';
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            feedback.textContent = '';
        } catch (error) {
            feedback.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });
};
