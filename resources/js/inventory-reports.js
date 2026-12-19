const root = document.querySelector('[data-inventory-reports]');
if (root) {
    const base = root.dataset.apiBase;
    const endpoints = {
        'product-stock': 'product-stock', batches: 'batches', 'low-stock': 'low-stock', expiry: 'expiry',
        purchases: 'purchases', 'stock-movements': 'stock-movements', 'customer-returns': 'customer-returns',
        'supplier-returns': 'supplier-returns', adjustments: 'adjustments', 'write-offs': 'write-offs',
    };
    const titles = {
        'product-stock': ['उत्पाद / स्टॉक', 'वर्तमान उपलब्ध स्टॉक और न्यूनतम स्टॉक की स्थिति।'],
        batches: ['बैच स्टॉक', 'बैच के अनुसार उपलब्ध मात्रा, लागत और एक्सपायरी।'],
        'low-stock': ['कम स्टॉक', 'न्यूनतम सीमा पर या उससे कम उपलब्ध स्टॉक वाले उत्पाद।'],
        expiry: ['एक्सपायरी', 'एक्सपायरी हो चुके और जल्द समाप्त होने वाले बैच।'],
        purchases: ['खरीद का रिकॉर्ड', 'दर्ज और अधूरे खरीद दस्तावेज़।'],
        'stock-movements': ['आवक-जावक का हिसाब', 'माल आने और जाने का रिकॉर्ड।'],
        'customer-returns': ['ग्राहक से वापसी', 'दर्ज ग्राहक वापसी का रिकॉर्ड।'],
        'supplier-returns': ['सप्लायर को वापसी', 'खरीदे गए बैच से सप्लायर को लौटाए माल का रिकॉर्ड।'],
        adjustments: ['स्टॉक मात्रा सुधार', 'स्टॉक में दर्ज मात्रा सुधार का रिकॉर्ड।'],
        'write-offs': ['खराब / समाप्त माल', 'खराब और एक्सपायरी माल का रिकॉर्ड।'],
    };
    const $ = (selector) => root.querySelector(selector);
    const esc = (value) => String(value ?? '—').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);
    const date = (value) => value ? new Date(value).toLocaleDateString('en-IN') : '—';
    const money = (value) => value === null || value === undefined ? '—' : '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const quantity = (value) => value === null || value === undefined ? '—' : Number(value).toLocaleString('en-IN', { maximumFractionDigits: 3 });
    let report = 'product-stock';
    let page = 1;
    let lastPage = 1;
    let debounce;
    const feedback = (message, error = false) => {
        const target = $('#inventory-report-feedback');
        target.className = error ? 'alert alert-danger' : 'small text-secondary';
        target.textContent = message;
    };
    const statusLabel = (value) => ({ posted: 'दर्ज', draft: 'अधूरा', POSTED: 'दर्ज', active: 'सक्रिय', inactive: 'निष्क्रिय', expired: 'समाप्त', expiring_soon: 'जल्द समाप्त', adequate: 'पर्याप्त', low: 'कम', not_configured: 'तय नहीं' })[value] || value || '—';
    const columns = {
        'product-stock': [['product_name','उत्पाद'],['product_code','कोड'],['unit.name','इकाई'],['available_quantity','उपलब्ध मात्रा','qty'],['minimum_stock_qty','न्यूनतम स्टॉक','qty'],['stock_status','स्टॉक स्थिति','status'],['is_active','स्थिति','active']],
        batches: [['product.name','उत्पाद'],['batch_code','बैच'],['received_at','प्राप्ति','date'],['expiry_date','एक्सपायरी','date'],['remaining_qty','शेष मात्रा','qty'],['product.unit.name','इकाई'],['unit_cost','प्रति इकाई लागत','money'],['expiry_status','एक्सपायरी स्थिति','status']],
        'low-stock': [['product_name','उत्पाद'],['product_code','कोड'],['unit.name','इकाई'],['available_quantity','उपलब्ध मात्रा','qty'],['minimum_stock_qty','न्यूनतम मात्रा','qty'],['shortage_quantity','कमी','qty']],
        expiry: [['product.name','उत्पाद'],['batch_code','बैच'],['expiry_date','एक्सपायरी','date'],['remaining_qty','मात्रा','qty'],['product.unit.name','इकाई'],['status','स्थिति','status']],
        purchases: [['document_number','दस्तावेज़'],['purchase_date','तारीख','date'],['supplier.name','सप्लायर'],['status','स्थिति','status'],['items_count','आइटम'],['invoice_total','बिल राशि','money'],['itc_eligible','ITC','boolean'],['creator.name','दर्ज किया','text']],
        'stock-movements': [['effective_at','तारीख / समय','date'],['product.name','उत्पाद'],['batch.batch_code','बैच'],['movement_type','मूवमेंट'],['direction','दिशा','direction'],['quantity','मात्रा','qty'],['source_type','स्रोत'],['actor.name','कर्मचारी']],
        'customer-returns': [['return_number','वापसी नंबर'],['return_date','तारीख','date'],['sale.number','बिक्री नंबर'],['customer.name','ग्राहक'],['return_amount','वापसी राशि','money'],['cash_refund_amount','नकद वापसी','money'],['credit_adjustment_amount','उधार समायोजन','money'],['status','स्थिति','status'],['items_count','आइटम']],
        'supplier-returns': [['document_number','वापसी नंबर'],['return_date','तारीख','date'],['supplier.name','सप्लायर'],['status','स्थिति','status'],['items_count','आइटम'],['creator.name','दर्ज किया']],
        adjustments: [['document_number','दस्तावेज़'],['adjustment_date','तारीख','date'],['reason','कारण'],['status','स्थिति','status'],['items_count','आइटम'],['creator.name','दर्ज किया']],
        'write-offs': [['document_number','दस्तावेज़'],['write_off_date','तारीख','date'],['status','स्थिति','status'],['items_count','आइटम'],['creator.name','दर्ज किया']],
    };
    const valueAt = (row, path) => path.split('.').reduce((value, key) => value?.[key], row);
    const cell = (row, [path, , type]) => {
        const value = valueAt(row, path);
        if (type === 'qty') return quantity(value);
        if (type === 'money') return money(value);
        if (type === 'date') return date(value);
        if (type === 'status') return esc(statusLabel(value));
        if (type === 'active') return value ? 'सक्रिय' : 'निष्क्रिय';
        if (type === 'boolean') return value ? 'हाँ' : 'नहीं';
        if (type === 'direction') return value === 'in' ? 'आवक' : value === 'out' ? 'जावक' : esc(value);
        return esc(value);
    };
    const summaryEntries = (summary) => {
        const labels = {
            product_count: 'उत्पाद', low_stock_product_count: 'कम स्टॉक उत्पाद', batch_count: 'बैच', positive_batch_count: 'सकारात्मक स्टॉक वाले बैच',
            expired_batch_count: 'एक्सपायरी बैच', expiring_batch_count: 'जल्द समाप्त बैच', movement_count: 'मूवमेंट', document_count: 'दस्तावेज़',
            posted_count: 'स्टॉक में दर्ज', draft_count: 'अधूरा', invoice_total: 'कुल खरीद राशि', return_amount: 'कुल वापसी राशि',
            cash_refund_amount: 'नकद वापसी', credit_adjustment_amount: 'उधार समायोजन',
        };
        return Object.entries(summary || {}).filter(([, value]) => typeof value !== 'object' && value !== null)
            .map(([key, value]) => [labels[key] || key.replaceAll('_', ' '), key.includes('amount') || key === 'invoice_total' ? money(value) : typeof value === 'number' ? quantity(value) : esc(value)]);
    };
    const buildQuery = () => {
        const params = new URLSearchParams({ page: String(page), per_page: $('[data-report-page-size]').value });
        const q = $('[data-report-search]').value.trim();
        const from = $('[data-report-from]').value;
        const to = $('[data-report-to]').value;
        const status = $('[data-report-status]').value;
        if (q) params.set('q', q);
        if (from) params.set('from', from);
        if (to) params.set('to', to);
        const statusReports = ['product-stock','low-stock','expiry','purchases','customer-returns','supplier-returns','adjustments','write-offs'];
        if (statusReports.includes(report) && status !== 'all') params.set('status', status);
        if (report === 'batches') params.set('expiry', status === 'all' ? 'all' : status === 'expired' ? 'expired' : status === 'expiring_soon' ? 'expiring' : 'active');
        return params;
    };
    const load = async () => {
        feedback('रिपोर्ट लोड हो रही है…');
        $('[data-report-table]').innerHTML = '<div class="p-4 text-secondary">लोड हो रहा है…</div>';
        try {
            const response = await fetch(base + '/' + endpoints[report] + '?' + buildQuery(), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(payload.message || 'रिपोर्ट लोड नहीं हो सकी।');
            const rows = payload.data || [];
            const meta = payload.meta || {};
            lastPage = Math.max(1, Number(meta.last_page || 1));
            const fields = columns[report];
            $('[data-report-table]').innerHTML = rows.length
                ? '<div class="inventory-report-table"><table class="table table-vcenter"><thead><tr>' + fields.map((field) => '<th>' + esc(field[1]) + '</th>').join('') + '</tr></thead><tbody>' +
                    rows.map((row) => '<tr>' + fields.map((field) => '<td data-label="' + esc(field[1]) + '">' + cell(row, field) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>'
                : '<div class="empty-state p-4"><h3>कोई रिकॉर्ड नहीं मिला</h3><p class="text-secondary mb-0">चुने गए फ़िल्टर के अनुसार कोई रिकॉर्ड उपलब्ध नहीं है।</p></div>';
            const entries = summaryEntries(meta.summary);
            $('[data-report-summary]').innerHTML = entries.length
                ? entries.map(([label, value]) => '<div class="col-6 col-md-3"><div class="content-card p-3 h-100"><div class="text-secondary small">' + esc(label) + '</div><div class="h2 mb-0">' + value + '</div></div></div>').join('')
                : '';
            $('[data-report-pagination]').innerHTML = '<span class="text-secondary small">कुल ' + esc(meta.total || 0) + ' रिकॉर्ड · पेज ' + page + ' / ' + lastPage + '</span>' +
                '<div class="btn-list"><button class="btn btn-outline-secondary btn-sm" type="button" data-report-page="prev" ' + (page <= 1 ? 'disabled' : '') + '>पिछला</button><button class="btn btn-outline-secondary btn-sm" type="button" data-report-page="next" ' + (page >= lastPage ? 'disabled' : '') + '>अगला</button></div>';
            feedback(rows.length ? 'रिपोर्ट अपडेट हो गई।' : 'फ़िल्टर के अनुसार कोई रिकॉर्ड नहीं मिला।');
        } catch (error) {
            $('[data-report-table]').innerHTML = '<div class="alert alert-danger m-3" role="alert">' + esc(error.message) + '</div>';
            $('[data-report-summary]').innerHTML = '';
            $('[data-report-pagination]').innerHTML = '';
            feedback(error.message, true);
        }
    };
    const setReport = (next) => {
        if (!endpoints[next]) return;
        report = next;
        page = 1;
        $('[data-report-title]').textContent = titles[report][0];
        $('[data-report-description]').textContent = titles[report][1];
        root.querySelectorAll('[data-report]').forEach((button) => {
            const active = button.dataset.report === report;
            button.classList.toggle('btn-primary', active);
            button.classList.toggle('btn-outline-secondary', !active);
            button.setAttribute('aria-pressed', String(active));
        });
        const dates = ['product-stock','batches','low-stock'].includes(report);
        root.querySelectorAll('[data-report-date-filter]').forEach((field) => field.classList.toggle('d-none', dates));
        const statusSelect = $('[data-report-status]');
        const statusOptions = ['product-stock', 'low-stock'].includes(report)
            ? [['all', 'सभी'], ['active', 'सक्रिय'], ['inactive', 'निष्क्रिय']]
            : report === 'expiry' || report === 'batches'
                ? [['all', 'सभी'], ['expired', 'Expired'], ['expiring_soon', 'जल्द समाप्त'], ...(report === 'batches' ? [['active', 'सक्रिय']] : [])]
                : [['all', 'सभी'], ['posted', 'स्टॉक में दर्ज'], ['draft', 'अधूरा']];
        statusSelect.innerHTML = statusOptions.map(([value, label]) => '<option value="' + value + '">' + label + '</option>').join('');
        statusSelect.value = ['purchases','supplier-returns','adjustments','write-offs','customer-returns'].includes(report) ? 'posted' : 'all';
        load();
    };
    root.querySelectorAll('[data-report-group]').forEach((button) => button.addEventListener('click', () => {
        const group = button.dataset.reportGroup;
        root.querySelectorAll('[data-report-group]').forEach((item) => {
            const active = item === button;
            item.classList.toggle('btn-primary', active);
            item.classList.toggle('btn-outline-secondary', !active);
            item.setAttribute('aria-pressed', String(active));
        });
        root.querySelectorAll('[data-report-group-item]').forEach((item) => {
            item.hidden = item.dataset.reportGroupItem !== group;
        });
        const first = root.querySelector('[data-report-group-item="'+group+'"]');
        if (first) setReport(first.dataset.report);
    }));
    root.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-report]');
        if (tab) setReport(tab.dataset.report);
        const pagination = event.target.closest('[data-report-page]');
        if (pagination) { page += pagination.dataset.reportPage === 'next' ? 1 : -1; load(); }
        if (event.target.closest('[data-report-apply]')) { page = 1; load(); }
        if (event.target.closest('[data-report-reset]')) {
            $('[data-report-search]').value = '';
            $('[data-report-from]').value = '';
            $('[data-report-to]').value = '';
            $('[data-report-status]').value = 'all';
            $('[data-report-page-size]').value = '20';
            page = 1;
            load();
        }
    });
    $('[data-report-search]').addEventListener('input', () => {
        window.clearTimeout(debounce);
        debounce = window.setTimeout(() => { page = 1; load(); }, 350);
    });
    $('[data-report-page-size]').addEventListener('change', () => { page = 1; load(); });
    setReport(report);
}
