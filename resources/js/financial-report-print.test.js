import test from 'node:test';
import assert from 'node:assert/strict';
import { buildFinancialReportPrintHtml, fetchAllReportPages } from './financial-report-print.js';

test('fetches every filtered report page and preserves the first-page summary', async () => {
    const requests = [];
    const fetchPage = async (url) => {
        requests.push(new URL(url, 'http://localhost'));
        const page = Number(requests.at(-1).searchParams.get('page'));
        return {
            ok: true,
            json: async () => ({
                data: [{ id: page }],
                summary: { grand_total: '125.00' },
                meta: { last_page: 2 },
            }),
        };
    };

    const result = await fetchAllReportPages(fetchPage, '/api/v1/reports/outstanding', { as_of: '2026-11-28', customer_id: '7' });

    assert.deepEqual(result.rows, [{ id: 1 }, { id: 2 }]);
    assert.deepEqual(result.summary, { grand_total: '125.00' });
    assert.equal(requests.length, 2);
    assert.equal(requests[0].searchParams.get('per_page'), '100');
    assert.equal(requests[1].searchParams.get('page'), '2');
    assert.equal(requests[1].searchParams.get('customer_id'), '7');
    assert.equal(requests[1].searchParams.get('as_of'), '2026-11-28');
});

test('stops and reports a failed page instead of printing incomplete data', async () => {
    let calls = 0;
    const fetchPage = async () => {
        calls += 1;
        return {
            ok: calls === 1,
            json: async () => calls === 1
                ? { data: [{ id: 1 }], meta: { last_page: 2 } }
                : { message: 'Page unavailable' },
        };
    };

    await assert.rejects(
        fetchAllReportPages(fetchPage, '/api/v1/reports/sales', {}),
        /Page unavailable/,
    );
    assert.equal(calls, 2);
});

test('renders all report types with their own columns and escapes untrusted values', () => {
    const cases = [
        ['outstanding', [{ name_hi: '<ग्राहक>', principal: '10.00', interest: '2.00', total: '12.00' }], 'लेट फीस'],
        ['sales', [{ sale_number: 'S-1', customer_name: '<script>alert(1)</script>', amount: '10.00', collected_amount: '4.00', remaining_amount: '6.00' }], 'बिक्री नंबर'],
        ['payments', [{ payment_number: 'P-1', payment_type: 'NORMAL', payment_method: 'UPI', amount: '10.00', reference_number: 'UTR-123', description: 'दुकान भुगतान', replacement_for_payment_number: 'P-OLD', reversal_payment_number: 'P-REV', reversal_payment_date: '2026-11-03', reversal_amount: '10.00', reversal_description: 'गलत जमा वापस' }], 'संदर्भ नंबर'],
        ['interest', [{ sale_number: 'S-1', posted_interest: '2.00', eligible_principal_basis: '10.00' }], 'दर्ज राशि लेट फीस'],
    ];

    for (const [report, rows, expectedColumn] of cases) {
        const html = buildFinancialReportPrintHtml({
            report,
            rows,
            summary: report === 'payments'
                ? {
                    gross_receipts: '11.00',
                    reversals: '2.00',
                    net_collection: '9.00',
                    normal_receipts: '10.00',
                    unverified_replacements: '1.00',
                    replacement_count: 1,
                    auto_settlements: '0.00',
                }
                : (report === 'sales'
                    ? { sale_count: 1, gross_sales: '10.00', collected_amount: '4.00', remaining_amount: '6.00' }
                    : { grand_total: '12.00', record_count: 1 }),
            filters: { customer: '<script>' },
            shopName: 'Test Shop',
        });

        assert.ok(html.includes(expectedColumn));
        assert.doesNotMatch(html, /Late Fee|Interest|ब्याज/);
        assert.match(html, /₹/);
        assert.match(html, /&lt;script&gt;/);
        assert.doesNotMatch(html, /<script>alert\(1\)<\/script>/);
        assert.match(html, /कुल रिकॉर्ड: 1/);
        if (report === 'sales') {
            assert.match(html, /जमा राशि/);
            assert.match(html, /बाकी राशि/);
            assert.ok(html.includes('₹4.00'));
            assert.ok(html.includes('₹6.00'));
            assert.match(html, /बाकी राशि में लेट फीस शामिल नहीं है/);
        }
        if (report === 'payments') {
            assert.match(html, /कुल उधारी प्राप्त/);
            assert.match(html, /पेमेंट रीवर्सल/);
            assert.match(html, /कुल शुद्ध उधारी प्राप्त/);
            assert.match(html, /बदली गई जमा \(संख्या\)/);
            assert.match(html, /बिक्री के नगद जमा/);
            assert.match(html, /summary-item--auto-settlement/);
            assert.match(html, /background:#ecfdf5;border-color:#86efac;color:#166534/);
            assert.doesNotMatch(html, /सामान्य जमा से प्राप्त रकम|बदली गई जमा से नई प्राप्त रकम/);
            assert.match(html, /UTR-123/);
            assert.match(html, /दुकान भुगतान/);
            assert.match(html, /पुरानी जमा: P-OLD/);
            assert.match(html, /बदली गई जमा/);
            assert.match(html, /payment-row--reversed/);
            assert.match(html, /text-decoration:line-through/);
            assert.match(html, /जमा वापसी: P-REV · तारीख: 2026-11-03 · राशि: ₹10\.00 · कारण: गलत जमा वापस/);
            assert.match(html, /बदली गई जमा · वापस/);
            assert.match(html, /कुल <strong>कुल उधारी प्राप्त<\/strong> में सामान्य जमा और बदली गई जमा से मिली नई रकम दोनों शामिल हैं। इसमें से जमा वापसी घटाने पर <strong>कुल शुद्ध उधारी प्राप्त<\/strong> होती है। बिक्री के साथ जमा इससे अलग दिखाई जाती है।/);
        }
        else if (report !== 'sales') assert.doesNotMatch(html, /इस बिक्री रजिस्टर में केवल बिक्री की मूल राशि का हिसाब दिखाया जाता है। जमा राशि और बाकी राशि में लेट फीस शामिल नहीं है। लेट फीस सहित ग्राहक का कुल बकाया देखने के लिए ग्राहक बकाया रिपोर्ट देखें।/);
    }
});

test('rejects an unknown report type', () => {
    assert.throws(
        () => buildFinancialReportPrintHtml({ report: 'unknown', rows: [], summary: {}, filters: {} }),
        /प्रिंट के लिए उपलब्ध नहीं/,
    );
});
