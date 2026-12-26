const root = document.querySelector('[data-inventory-stock]');
if (root) {
    const api = '/api/v1/inventory';
    const baseApi = '/api/v1';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const drawer = document.querySelector('#inventory-action-drawer')?.closest('.kk-drawer-root');
    const drawerContent = drawer?.querySelector('[data-inventory-drawer-content]');
    const stockSaveButton = drawer?.querySelector('[data-stock-save]');
    const canManage = root.dataset.canManage === '1';
    let products = [], suppliers = [], currentKind = 'purchase', currentDocument = null;
    let productSearchTimer, productSearchRequest = 0;

    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const money = value => new Intl.NumberFormat('en-IN', {style:'currency', currency:'INR'}).format(Number(value || 0));
    const notify = (message, error = false) => window.dispatchEvent(new CustomEvent('kk-toast:show', {detail:{message, variant:error?'error':'success'}}));
    async function call(path, options = {}) {
        const response = await fetch(api + path, {credentials:'same-origin', ...options, headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf,...(options.headers || {})}});
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'अनुरोध पूरा नहीं हो सका।');
        return payload;
    }
    const open = title => drawer?.dispatchEvent(new CustomEvent('kk-drawer:open', {detail:{title,width:'wide'}}));
    const close = () => drawer?.dispatchEvent(new CustomEvent('kk-drawer:close'));
    const today = () => new Date().toLocaleDateString('en-CA');

    function table(headers, rows, empty = 'कोई रिकॉर्ड नहीं मिला।', rightAlignedColumns = []) {
        const rightAligned = new Set(rightAlignedColumns);
        const labelledRows = rows.map(row => {
            let column = 0;
            return row.replace(/<td(?=[\s>])/g, () => {
                const label = esc(headers[column++] || '');
                return '<td data-label="'+label+'"';
            });
        });
        return rows.length
            ? '<div class="inventory-stock-table"><table class="table table-vcenter card-table"><thead><tr>' + headers.map((label, index)=>'<th'+(rightAligned.has(index)?' class="text-end"':'')+'>'+label+'</th>').join('') + '</tr></thead><tbody>' + labelledRows.join('') + '</tbody></table></div>'
            : '<div class="inventory-stock-empty"><span class="inventory-stock-empty-icon"><i class="ti ti-inbox" aria-hidden="true"></i></span><strong>' + esc(empty) + '</strong><span>फ़िल्टर बदलकर दोबारा देखें या नया रिकॉर्ड दर्ज करें।</span></div>';
    }

    function documentRows(items, kind) {
        return items.map(doc => {
            const date = kind === 'purchase' ? doc.purchase_date : doc.stock_date;
            const actions = '<button class="btn btn-sm btn-outline-secondary me-1" data-doc-view="'+doc.id+'" data-kind="'+kind+'">देखें</button>' + (canManage && doc.status === 'draft'
                ? '<button class="btn btn-sm btn-outline-secondary me-1" data-doc-edit="'+doc.id+'" data-kind="'+kind+'">संपादित</button><button class="btn btn-sm btn-primary" data-doc-post="'+doc.id+'" data-kind="'+kind+'">स्टॉक में दर्ज करें</button>'
                : '');
            return '<tr><td><strong>'+esc(doc.document_number)+'</strong></td><td>'+esc(date)+'</td>'+(kind==='purchase'?'<td>'+esc(doc.supplier?.name || '—')+'</td>':'')+'<td><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'स्टॉक में दर्ज':'अभी पोस्ट नहीं हुआ')+'</span></td><td class="text-end">'+esc(doc.items_count)+'</td>'+(kind==='purchase'?'<td class="text-end">'+money(doc.invoice_total)+'</td>':'')+'<td>'+esc(doc.created_by?.name || '—')+'</td><td class="text-end">'+actions+'</td></tr>';
        });
    }

    async function loadDocuments(kind) {
        const panel = root.querySelector('[data-stock-panel="'+(kind==='purchase'?'purchases':'opening')+'"]');
        const target = panel.querySelector('[data-stock-documents]');
        const status = panel.querySelector('[data-doc-status]')?.value || 'all';
        const path = kind === 'purchase' ? '/purchases' : '/opening-stocks';
        const payload = await call(path+'?status='+encodeURIComponent(status)+'&pageSize=50');
        const rows = documentRows(payload.data || [], kind);
        target.innerHTML = kind === 'purchase'
            ? table(['दस्तावेज़ नंबर', 'तारीख', 'सप्लायर', 'स्थिति', 'आइटम', 'बिल कुल', 'बनाने वाले', 'कार्रवाई'], rows, 'कोई रिकॉर्ड नहीं मिला।', [4, 5, 7])
            : table(['दस्तावेज़ नंबर', 'तारीख', 'स्थिति', 'आइटम', 'बनाने वाले', 'कार्रवाई'], rows, 'कोई रिकॉर्ड नहीं मिला।', [3, 5]);
    }

    async function loadSupplierOptions() {
        const payload = await call('/suppliers?status=active');
        suppliers = payload.data || [];
    }

    function renderBatchDetails(batches, unitName = '') {
        if (!batches.length) {
            return '<div class="inventory-stock-empty"><strong>इस उत्पाद का कोई बैच दर्ज नहीं है।</strong></div>';
        }

        const labels = ['बैच कोड', 'निर्माण', 'समाप्ति', 'उपलब्ध मात्रा', 'इकाई लागत', 'स्थिति'];
        const rows = batches.map(batch => {
            const values = [
                esc(batch.batch_code || '—'),
                esc(batch.manufacturing_date || '—'),
                esc(batch.expiry_date || 'नहीं दी गई'),
                esc(batch.remaining_qty)+' '+esc(batch.product?.unit?.name || unitName || ''),
                esc(money(batch.unit_cost)),
                batch.is_expired ? '<span class="text-danger">समाप्त</span>' : '<span class="text-success">मान्य</span>',
            ];
            return '<tr>'+values.map((value,index) =>
                '<td data-label="'+labels[index]+'"'+(index===3||index===4?' class="text-end"':'')+'>'+value+'</td>'
            ).join('')+'</tr>';
        }).join('');

        return '<div class="inventory-stock-batch-cards"><table class="table table-sm table-vcenter mb-0 stock-batch-details-table"><thead><tr>'+
            labels.map((label,index)=>'<th'+(index===3||index===4?' class="text-end"':'')+'>'+label+'</th>').join('')+
            '</tr></thead><tbody>'+rows+'</tbody></table></div>';
    }

    async function fetchProductBatches(productId) {
        const params = new URLSearchParams({product_id:String(productId), expiry:'all', availability:'all', pageSize:'100'});
        const first = await call('/batches?'+params);
        const batches = [...(first.data || [])];
        const lastPage = Number(first.meta?.last_page || first.last_page || 1);
        for (let page = 2; page <= lastPage; page++) {
            params.set('page', String(page));
            const next = await call('/batches?'+params);
            batches.push(...(next.data || []));
        }
        return batches;
    }

    async function loadBatches() {
        const panel = root.querySelector('[data-stock-panel="batches"]');
        const expiry = panel.querySelector('[data-batch-expiry]').value;
        const availability = panel.querySelector('[data-batch-availability]').value;
        const params = new URLSearchParams({expiry, availability});
        const summary = await call('/product-stock-summary?'+params);
        const summaryRows = (summary.data || []).map(product => {
            const productId = Number(product.product_id);
            const rowId = 'stock-product-batches-'+productId;
            const quantity = Number(product.available_quantity || 0);
            const minimum = Number(product.minimum_stock_qty || 0);
            const lowStock = quantity <= minimum;
            const count = Number(product.batches_count || 0);
            const productName = esc(product.product_name);
            const quantityLabel = esc(product.available_quantity)+' '+esc(product.unit_name || '');
            const batchTrigger = (label, className, kind = 'label') =>
                '<button type="button" class="inventory-stock-batch-trigger '+className+'" data-product-batches-toggle="'+rowId+'" data-product-id="'+productId+'" data-batch-toggle-kind="'+kind+'" aria-expanded="false" aria-label="बैच देखें: '+productName+'">'+label+'</button>';
            const batchAction = count > 0
                ? batchTrigger('<i class="ti ti-eye me-1" aria-hidden="true"></i> बैच देखें ('+count+')', 'btn btn-sm btn-outline-secondary', 'action')
                : '<span class="text-secondary small">बैच नहीं</span>';
            const productCell = count > 0
                ? batchTrigger('<strong>'+productName+'</strong>', 'inventory-stock-product-trigger')
                : '<strong>'+productName+'</strong>';
            const quantityCell = count > 0
                ? batchTrigger(quantityLabel, 'inventory-stock-quantity-trigger')
                : quantityLabel;

            return '<tr class="'+(lowStock?'inventory-stock-low-row':'')+'"><td>'+productCell+'</td>'+
                '<td class="text-end">'+quantityCell+'</td>'+
                '<td class="text-end">'+esc(product.minimum_stock_qty ?? '—')+'</td>'+
                '<td>'+(product.is_active?'<span class="text-success">सक्रिय</span>':'<span class="text-secondary">निष्क्रिय</span>')+'</td>'+
                '<td class="text-end">'+batchAction+'</td></tr>'+
                '<tr class="d-none" data-product-batches-row="'+rowId+'"><td colspan="5" class="bg-light-lt"><div class="p-2" data-product-batches-content="'+rowId+'"></div></td></tr>';
        });

        panel.querySelector('[data-product-stock-summary]').innerHTML =
            '<h3 class="h4 mb-2">उत्पाद का उपलब्ध स्टॉक</h3>'+
            table(['उत्पाद','उपलब्ध स्टॉक','न्यूनतम स्टॉक','स्थिति','बैच विवरण'],summaryRows,'चुने गए फ़िल्टर में कोई उत्पाद नहीं मिला।',[1,2,4]);
        panel.querySelector('[data-stock-batches]').innerHTML = '';
    }

    async function loadMovements() {
        const panel = root.querySelector('[data-stock-panel="movements"]');
        const params = new URLSearchParams({pageSize:'100'});
        const from = panel.querySelector('[data-movement-from]').value;
        const to = panel.querySelector('[data-movement-to]').value;
        if(from) params.set('from',from);
        if(to) params.set('to',to);
        const payload = await call('/stock-movements?'+params);
        const labels = {opening_stock_in:'ओपनिंग स्टॉक',purchase_in:'खरीद',sale_out:'बिक्री',adjustment_in:'समायोजन (+)',adjustment_out:'समायोजन (-)',damage_out:'क्षति',expiry_out:'समाप्ति',customer_return_in:'ग्राहक वापसी',supplier_return_out:'सप्लायर वापसी'};
        const rows = (payload.data || []).map(m => '<tr><td>'+esc(new Date(m.effective_at).toLocaleString('en-IN'))+'</td><td>'+esc(m.product.name)+'</td><td>'+esc(m.batch.batch_code || '—')+'</td><td>'+esc(labels[m.movement_type] || m.movement_type)+'</td><td>'+esc(m.direction==='in'?'आवक':'जावक')+'</td><td class="text-end">'+esc(m.quantity)+'</td><td>'+esc(m.actor?.name || '—')+'</td></tr>');
        panel.querySelector('[data-stock-movements]').innerHTML = table(['तारीख','उत्पाद','बैच','प्रकार','दिशा','मात्रा','कर्मचारी'],rows,'कोई रिकॉर्ड नहीं मिला।',[5]);
    }

    async function loadAlerts() {
        const panel = root.querySelector('[data-stock-panel="alerts"] [data-stock-alerts]');
        const [low, expiry] = await Promise.all([call('/alerts/low-stock'), call('/alerts/expiry')]);
        const lowItems = low.data || [];
        const expiryItems = expiry.data || [];
        const lowRows = lowItems.map(x => '<tr><td>'+esc(x.product_name)+'</td><td class="text-end">'+esc(x.available_quantity)+'</td><td class="text-end">'+esc(x.minimum_stock_qty)+'</td></tr>');
        const expiryRows = expiryItems.map(x => '<tr><td>'+esc(x.product_name)+'</td><td>'+esc(x.batch_code || '—')+'</td><td>'+esc(x.expiry_date)+'</td><td>'+ (x.status==='expired'?'<span class="text-danger">समाप्त</span>':'<span class="text-warning">समाप्ति नज़दीक</span>') +'</td><td class="text-end">'+esc(x.remaining_qty)+'</td></tr>');
        const alertState = {
            low: {rows:lowRows, headers:['उत्पाद','उपलब्ध मात्रा','न्यूनतम मात्रा'], empty:'कम स्टॉक की कोई चेतावनी नहीं।', rightAligned:[1,2], page:1},
            expiry: {rows:expiryRows, headers:['उत्पाद','बैच','समाप्ति तारीख','स्थिति','मात्रा'], empty:'समाप्ति की कोई चेतावनी नहीं।', rightAligned:[4], page:1},
        };
        panel.__alertPagination = alertState;

        const renderList = type => {
            const state = panel.__alertPagination[type];
            const pageSize = 5;
            const total = state.rows.length;
            const lastPage = Math.max(1, Math.ceil(total / pageSize));
            state.page = Math.min(Math.max(1, state.page), lastPage);
            const firstRecord = total ? ((state.page - 1) * pageSize) + 1 : 0;
            const lastRecord = Math.min(state.page * pageSize, total);
            const visibleRows = state.rows.slice(firstRecord - 1, lastRecord);
            const pageItems = [];
            const addPage = number => pageItems.push(
                '<li class="page-item'+(number===state.page?' active':'')+'"><button type="button" class="page-link" data-alert-page="'+type+'" data-page="'+number+'"'+(number===state.page?' aria-current="page"':'')+'>'+number+'</button></li>'
            );
            const addEllipsis = () => pageItems.push('<li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>');
            if (lastPage <= 7) {
                for (let number=1; number<=lastPage; number+=1) addPage(number);
            } else {
                addPage(1);
                if (state.page > 3) addEllipsis();
                for (let number=Math.max(2,state.page-1); number<=Math.min(lastPage-1,state.page+1); number+=1) addPage(number);
                if (state.page < lastPage-2) addEllipsis();
                addPage(lastPage);
            }
            const pagination = total > pageSize
                ? '<div class="customer-pagination-wrap d-flex flex-wrap align-items-center justify-content-between gap-3">'+
                    '<span class="customer-pagination-summary text-secondary small" aria-live="polite">कुल '+total+' में से '+firstRecord+'–'+lastRecord+' रिकॉर्ड</span>'+
                    '<div class="customer-pagination-controls d-flex flex-wrap align-items-center gap-3"><nav aria-label="अलर्ट सूची के पृष्ठ"><ul class="pagination">'+
                    '<li class="page-item'+(state.page===1?' disabled':'')+'"><button type="button" class="page-link" data-alert-page="'+type+'" data-page="'+(state.page-1)+'"'+(state.page===1?' disabled aria-disabled="true"':'')+' aria-label="पिछला पृष्ठ"><i class="ti ti-chevron-left" aria-hidden="true"></i></button></li>'+
                    pageItems.join('')+
                    '<li class="page-item'+(state.page===lastPage?' disabled':'')+'"><button type="button" class="page-link" data-alert-page="'+type+'" data-page="'+(state.page+1)+'"'+(state.page===lastPage?' disabled aria-disabled="true"':'')+' aria-label="अगला पृष्ठ"><i class="ti ti-chevron-right" aria-hidden="true"></i></button></li>'+
                    '</ul></nav></div></div>'
                : '';
            return table(state.headers, visibleRows, state.empty, state.rightAligned) + pagination;
        };

        if (!panel.dataset.alertPaginationBound) {
            panel.addEventListener('click', event => {
                const button = event.target.closest('[data-alert-page]');
                if (!button || button.disabled) return;
                const type = button.dataset.alertPage;
                const state = panel.__alertPagination?.[type];
                if (!state) return;
                state.page = Number(button.dataset.page || 1);
                const target = panel.querySelector('[data-alert-list="'+type+'"]');
                if (target) target.innerHTML = renderList(type);
            });
            panel.dataset.alertPaginationBound = '1';
        }

        panel.innerHTML = '<div class="inventory-stock-metrics">'+
            '<div class="inventory-stock-metric inventory-stock-metric-warning"><span class="inventory-stock-metric-icon"><i class="ti ti-package-off" aria-hidden="true"></i></span><div><span>कम स्टॉक वाले उत्पाद</span><strong>'+lowItems.length+'</strong><small>न्यूनतम तय मात्रा से नीचे</small></div></div>'+
            '<div class="inventory-stock-metric inventory-stock-metric-expiry"><span class="inventory-stock-metric-icon"><i class="ti ti-calendar-exclamation" aria-hidden="true"></i></span><div><span>एक्सपायरी वाले बैच</span><strong>'+expiryItems.length+'</strong><small>समाप्त या जल्द समाप्त होने वाले</small></div></div></div>'+
            '<section class="inventory-stock-alert-section mb-4"><div class="inventory-stock-section-heading"><div><h3>कम स्टॉक</h3><p>जिन उत्पादों की मात्रा तय सीमा से कम है।</p></div><span>'+lowItems.length+' उत्पाद</span></div><div data-alert-list="low">'+renderList('low')+'</div></section>'+
            '<section class="inventory-stock-alert-section"><div class="inventory-stock-section-heading"><div><h3>एक्सपायरी पर ध्यान दें</h3><p>समाप्त या जल्द समाप्त होने वाले बैच।</p></div><span>'+expiryItems.length+' बैच</span></div><div data-alert-list="expiry">'+renderList('expiry')+'</div></section>';
    }

    async function loadReconciliation() {
        const panel = root.querySelector('[data-stock-panel="reconciliation"]');
        const onlyMismatches = panel.querySelector('[data-reconciliation-mismatches]').checked;
        const payload = await call('/reconciliation?mismatches_only='+(onlyMismatches?'1':'0')+'&pageSize=100');
        const rows = (payload.data || []).map(row => '<tr><td>'+esc(row.product_name)+'</td><td>'+esc(row.batch_code || '—')+'</td><td class="text-end">'+esc(row.projected_quantity)+'</td><td class="text-end">'+esc(row.ledger_quantity)+'</td><td class="text-end">'+esc(row.difference)+'</td><td>'+(row.is_reconciled?'<span class="text-success">मिला हुआ</span>':'<span class="text-danger">अंतर</span>')+'</td></tr>');
        const mismatchCount = payload.meta?.mismatches ?? 0;
        panel.querySelector('[data-stock-reconciliation]').innerHTML = '<div class="inventory-stock-metrics inventory-stock-reconciliation-metrics"><div class="inventory-stock-metric"><span class="inventory-stock-metric-icon"><i class="ti ti-boxes" aria-hidden="true"></i></span><div><span>जाँचे गए बैच</span><strong>'+esc(payload.meta?.total || 0)+'</strong><small>कुल रिकॉर्ड</small></div></div><div class="inventory-stock-metric '+(mismatchCount?'inventory-stock-metric-warning':'inventory-stock-metric-healthy')+'"><span class="inventory-stock-metric-icon"><i class="ti '+(mismatchCount?'ti-alert-triangle':'ti-circle-check')+'" aria-hidden="true"></i></span><div><span>मात्रा में अंतर</span><strong>'+esc(mismatchCount)+'</strong><small>'+(mismatchCount?'जाँच की ज़रूरत है':'सभी मात्रा मेल खाती हैं')+'</small></div></div></div>'+table(['उत्पाद','बैच','दर्ज मात्रा','स्टॉक हिसाब में मात्रा','अंतर','स्थिति'],rows,'कोई बैच रिकॉर्ड नहीं मिला।',[2,3,4]);
    }

    async function loadAdjustments() {
        const panel = root.querySelector('[data-stock-panel="adjustments"]');
        const status = panel.querySelector('[data-adjustment-status]')?.value || 'all';
        const payload = await call('/adjustments?status='+encodeURIComponent(status)+'&pageSize=50');
        const rows = (payload.data || []).map(doc => {
            const actions = '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-adjustment-view="'+doc.id+'">देखें</button>' +
                (canManage && doc.status === 'draft'
                    ? '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-adjustment-edit="'+doc.id+'">संपादित</button><button type="button" class="btn btn-sm btn-primary" data-adjustment-post="'+doc.id+'">स्टॉक में दर्ज करें</button>'
                    : '');
            return '<tr><td><strong>'+esc(doc.document_number)+'</strong></td><td>'+esc(doc.adjustment_date)+'</td><td><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'स्टॉक में दर्ज':'अभी पोस्ट नहीं हुआ')+'</span></td><td class="text-end">'+esc(doc.items_count)+'</td><td>'+esc(doc.reason)+'</td><td>'+esc(doc.created_by?.name || '—')+'</td><td class="text-end">'+actions+'</td></tr>';
        });
        panel.querySelector('[data-stock-adjustments]').innerHTML = table(
            ['दस्तावेज़ नंबर','तारीख','स्थिति','आइटम','कारण','बनाने वाले','कार्रवाई'],
            rows,
            'अभी कोई स्टॉक एडजस्टमेंट नहीं है।',
            [3,6],
        );
    }

    async function adjustmentBatches(productId) {
        if (!productId) return [];
        const params = new URLSearchParams({product_id:String(productId), availability:'all', expiry:'all', pageSize:'100'});
        const firstPage = await call('/batches?'+params);
        const batches = [...(firstPage.data || [])];
        const lastPage = Number(firstPage.meta?.last_page || firstPage.last_page || 1);
        for (let page = 2; page <= lastPage; page++) {
            params.set('page', String(page));
            const nextPage = await call('/batches?'+params);
            batches.push(...(nextPage.data || []));
        }
        return batches;
    }

    async function writeOffBatches(productId) {
        if (!productId) return [];
        const params = new URLSearchParams({product_id:String(productId), availability:'available', expiry:'all', pageSize:'100'});
        const firstPage = await call('/batches?'+params);
        const batches = [...(firstPage.data || [])];
        const lastPage = Number(firstPage.meta?.last_page || firstPage.last_page || 1);
        for (let page = 2; page <= lastPage; page++) {
            params.set('page', String(page));
            const nextPage = await call('/batches?'+params);
            batches.push(...(nextPage.data || []));
        }
        return batches;
    }

    async function loadWriteOffs() {
        const panel = root.querySelector('[data-stock-panel="write-offs"]');
        const status = panel.querySelector('[data-writeoff-status]')?.value || 'all';
        const payload = await call('/write-offs?status='+encodeURIComponent(status)+'&pageSize=50');
        const rows = (payload.data || []).map(doc => {
            const actions = '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-writeoff-view="'+doc.id+'">देखें</button>' +
                (canManage && doc.status === 'draft'
                    ? '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-writeoff-edit="'+doc.id+'">संपादित</button><button type="button" class="btn btn-sm btn-primary" data-writeoff-post="'+doc.id+'">स्टॉक में दर्ज करें</button>'
                    : '');
            return '<tr><td><strong>'+esc(doc.document_number)+'</strong></td><td>'+esc(doc.write_off_date)+'</td><td><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'स्टॉक में दर्ज':'अभी पोस्ट नहीं हुआ')+'</span></td><td class="text-end">'+esc(doc.items_count)+'</td><td>'+esc(doc.created_by?.name || '—')+'</td><td class="text-end">'+actions+'</td></tr>';
        });
        panel.querySelector('[data-stock-write-offs]').innerHTML = table(
            ['दस्तावेज़ नंबर','तारीख','स्थिति','आइटम','बनाने वाले','कार्रवाई'],
            rows,
            'अभी कोई खराब / समाप्त माल नहीं है।',
            [3,5],
        );
    }

    async function writeOffItemMarkup(item = {}) {
        const selectedProductId = Number(item.product_id || item.product?.id || 0);
        const productOptions = products.map(product => '<option value="'+product.id+'" '+(Number(product.id)===selectedProductId?'selected':'')+'>'+esc(product.name)+' ('+esc(product.unit?.name || '')+')</option>').join('');
        const batches = selectedProductId ? await writeOffBatches(selectedProductId) : [];
        const selectedBatchId = Number(item.batch_id || item.batch?.id || 0);
        const batchOptions = batches.map(batch => '<option value="'+batch.id+'" '+(Number(batch.id)===selectedBatchId?'selected':'')+'>'+esc(batch.batch_code || ('बैच #'+batch.id))+' · बचा '+esc(batch.remaining_qty)+' · समाप्ति '+esc(batch.expiry_date || 'नहीं')+'</option>').join('');
        return '<div class="border rounded p-3 mb-3" data-writeoff-item>' +
            '<div class="d-flex justify-content-between align-items-center mb-3"><strong>खराब / समाप्त माल का विवरण</strong><button type="button" class="btn btn-sm btn-outline-danger" data-writeoff-item-remove>हटाएँ</button></div>' +
            '<div class="row g-3">' +
            '<div class="col-md-6"><label class="form-label">उत्पाद *</label><select class="form-select" name="product_id" required><option value="">उत्पाद चुनें</option>'+productOptions+'</select></div>' +
            '<div class="col-md-6"><label class="form-label">बैच *</label><select class="form-select" name="batch_id" required><option value="">पहले उत्पाद चुनें</option>'+batchOptions+'</select></div>' +
            '<div class="col-md-4"><label class="form-label">कार्रवाई *</label><select class="form-select" name="write_off_type" required><option value="damage" '+(item.write_off_type==='expiry'?'':'selected')+'>डैमेज / खराब</option><option value="expiry" '+(item.write_off_type==='expiry'?'selected':'')+'>एक्सपायरी</option></select></div>' +
            '<div class="col-md-4"><label class="form-label">मात्रा *</label><input class="form-control" name="quantity" type="number" min="0.001" step="0.001" required value="'+esc(item.quantity || '')+'"></div>' +
            '<div class="col-md-4"><label class="form-label">कारण *</label><input class="form-control" name="reason" minlength="3" maxlength="1000" required value="'+esc(item.reason || '')+'" placeholder="जैसे: पैक फट गया"></div>' +
            '</div><div class="form-hint mt-2">चुने गए बैच में पर्याप्त बचा स्टॉक होना चाहिए। एक्सपायरी में खराब माल के लिए बैच की समाप्ति तारीख निकल चुकी होनी चाहिए।</div></div>';
    }

    async function writeOffForm(doc = null) {
        currentDocument = doc;
        await loadProducts();
        for (const item of (doc?.items || [])) {
            const productId = Number(item.product_id || item.product?.id);
            if (productId && !products.some(product => Number(product.id) === productId)) {
                const response = await fetch(baseApi+'/products/'+productId, {credentials:'same-origin', headers:{Accept:'application/json'}});
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'उत्पाद लोड नहीं हो सका।');
                products.push(payload.data || payload);
            }
        }
        const items = doc?.items?.length ? doc.items : [{}];
        const itemHtml = [];
        for (const item of items) itemHtml.push(await writeOffItemMarkup(item));
        stockSaveButton?.classList.remove('d-none');
        stockSaveButton?.setAttribute('form', 'inventory-writeoff-form');
        stockSaveButton.textContent = 'अभी सेव करें';
        drawerContent.innerHTML = '<form id="inventory-writeoff-form" class="d-grid gap-3">' +
            '<div><label class="form-label">खराब / समाप्त माल की तारीख *</label><input class="form-control" type="date" name="write_off_date" required value="'+esc(doc?.write_off_date || today())+'"></div>' +
            '<div><label class="form-label">आइटम *</label><div data-writeoff-items>'+itemHtml.join('')+'</div><button type="button" class="btn btn-outline-secondary" data-writeoff-item-add><i class="ti ti-plus me-1"></i> एक और आइटम जोड़ें</button></div>' +
            '<div><label class="form-label">टिप्पणी</label><textarea class="form-control" name="notes" rows="2" maxlength="5000">'+esc(doc?.notes || '')+'</textarea></div>' +
            '<div class="alert alert-info mb-0">अभी सेव करने से स्टॉक नहीं बदलेगा। स्टॉक में दर्ज करने पर खराब या समाप्त माल की मात्रा चुने हुए बैच से घटेगी। ग्राहक का बकाया और Financial Ledger प्रभावित नहीं होंगे।</div></form>';
        open(doc ? 'खराब / समाप्त माल संपादित करें' : 'नया खराब / समाप्त माल');
    }

    async function showWriteOff(doc) {
        stockSaveButton?.classList.add('d-none');
        const rows = (doc.items || []).map(item => '<tr><td>'+esc(item.product?.name || '—')+'</td><td>'+esc(item.batch?.batch_code || ('बैच #'+item.batch?.id || '—'))+'</td><td>'+esc(item.write_off_type==='damage'?'डैमेज':'एक्सपायरी')+'</td><td class="text-end">'+esc(item.quantity)+'</td><td>'+esc(item.reason)+'</td></tr>');
        drawerContent.innerHTML = '<div class="d-grid gap-3"><div class="d-flex justify-content-between"><div><div class="text-secondary small">दस्तावेज़ नंबर</div><strong>'+esc(doc.document_number)+'</strong></div><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'स्टॉक में दर्ज':'अभी पोस्ट नहीं हुआ')+'</span></div>' +
            '<div><div class="text-secondary small">तारीख</div><strong>'+esc(doc.write_off_date)+'</strong></div>' +
            table(['उत्पाद','बैच','प्रकार','मात्रा','कारण'],rows,'कोई आइटम नहीं है।',[3]) +
            '<div><div class="text-secondary small">टिप्पणी</div>'+esc(doc.notes || '—')+'</div><div class="text-secondary small">बनाने वाले: '+esc(doc.created_by?.name || '—')+' · स्टॉक में दर्ज करने वाले: '+esc(doc.posted_by?.name || '—')+'</div></div>';
        open('डैमेज / एक्सपायरी विवरण');
    }

    async function adjustmentItemMarkup(item = {}) {
        const selectedProductId = Number(item.product_id || item.product?.id || 0);
        const productOptions = products.map(product => '<option value="'+product.id+'" '+(Number(product.id)===selectedProductId?'selected':'')+'>'+esc(product.name)+' ('+esc(product.unit?.name || '')+')</option>').join('');
        const isNew = item.batch_mode === 'new_batch';
        const batches = selectedProductId && !isNew ? await adjustmentBatches(selectedProductId) : [];
        const selectedBatchId = Number(item.batch_id || item.batch?.id || 0);
        const batchOptions = batches.map(batch => '<option value="'+batch.id+'" '+(Number(batch.id)===selectedBatchId?'selected':'')+'>'+esc(batch.batch_code || ('बैच #'+batch.id))+' · बचा '+esc(batch.remaining_qty)+' · लागत ₹'+esc(batch.unit_cost)+'</option>').join('');
        const inSelected = item.adjustment_type !== 'adjustment_out';
        return '<div class="border rounded p-3 mb-3" data-adjustment-item>' +
            '<div class="d-flex justify-content-between align-items-center mb-3"><strong>एडजस्टमेंट आइटम</strong><button type="button" class="btn btn-sm btn-outline-danger" data-adjustment-item-remove>हटाएँ</button></div>' +
            '<div class="row g-3">' +
            '<div class="col-md-6"><label class="form-label">उत्पाद *</label><select class="form-select" name="product_id" required><option value="">उत्पाद चुनें</option>'+productOptions+'</select></div>' +
            '<div class="col-md-6"><label class="form-label">प्रकार *</label><select class="form-select" name="adjustment_type"><option value="adjustment_in" '+(inSelected?'selected':'')+'>स्टॉक बढ़ाएँ (+)</option><option value="adjustment_out" '+(!inSelected?'selected':'')+'>स्टॉक घटाएँ (−)</option></select></div>' +
            '<div class="col-md-6"><label class="form-label">बैच विकल्प *</label><select class="form-select" name="batch_mode"><option value="existing_batch" '+(!isNew?'selected':'')+'>मौजूदा बैच</option><option value="new_batch" '+(isNew?'selected':'')+'>नया बैच (केवल स्टॉक बढ़ाने पर)</option></select></div>' +
            '<div class="col-md-6" data-adjustment-existing-batch '+(isNew?' hidden':'')+'><label class="form-label">मौजूदा बैच *</label><select class="form-select" name="batch_id" required><option value="">बैच चुनें</option>'+batchOptions+'</select></div>' +
            '<div class="col-md-6" data-adjustment-new-batch '+(isNew?'':' hidden')+'><label class="form-label">नया बैच कोड (वैकल्पिक)</label><input class="form-control" name="batch_code" maxlength="255" value="'+esc(item.batch_code || '')+'"></div>' +
            '<div class="col-md-4"><label class="form-label">मात्रा *</label><input class="form-control" name="quantity" type="number" min="0.001" step="0.001" required value="'+esc(item.quantity || '')+'"></div>' +
            '<div class="col-md-4" data-adjustment-new-batch '+(isNew?'':' hidden')+'><label class="form-label">इकाई लागत (₹) *</label><input class="form-control" name="unit_cost" type="number" min="0" step="0.0001"  value="'+esc(item.unit_cost ?? '0.0000')+'"></div>' +
            '<div class="col-md-4" data-adjustment-new-batch '+(isNew?'':' hidden')+'><label class="form-label">निर्माण तारीख</label><input class="form-control" name="manufacturing_date" type="date" value="'+esc(item.manufacturing_date || '')+'"></div>' +
            '<div class="col-md-4" data-adjustment-new-batch '+(isNew?'':' hidden')+'><label class="form-label">समाप्ति तारीख</label><input class="form-control" name="expiry_date" type="date" value="'+esc(item.expiry_date || '')+'"></div>' +
            '</div><div class="form-hint mt-2">स्टॉक घटाने पर चुने गए बैच में पर्याप्त मात्रा होना आवश्यक है। मौजूदा बैच की लागत/पहचान नहीं बदलेगी।</div></div>';
    }

    async function adjustmentForm(doc = null) {
        currentDocument = doc;
        await loadProducts();
        for (const item of (doc?.items || [])) {
            const productId = Number(item.product_id || item.product?.id);
            if (productId && !products.some(product => Number(product.id) === productId)) {
                const response = await fetch(baseApi+'/products/'+productId, {credentials:'same-origin', headers:{Accept:'application/json'}});
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'उत्पाद लोड नहीं हो सका।');
                products.push(payload.data || payload);
            }
        }
        const items = doc?.items?.length ? doc.items : [{}];
        const itemHtml = [];
        for (const item of items) itemHtml.push(await adjustmentItemMarkup(item));
        stockSaveButton?.classList.remove('d-none');
        stockSaveButton?.setAttribute('form', 'inventory-adjustment-form');
        stockSaveButton.textContent = 'अभी सेव करें';
        drawerContent.innerHTML = '<form id="inventory-adjustment-form" class="d-grid gap-3">' +
            '<div class="row g-3"><div class="col-md-6"><label class="form-label">एडजस्टमेंट तारीख *</label><input class="form-control" type="date" name="adjustment_date" required value="'+esc(doc?.adjustment_date || today())+'"></div>' +
            '<div class="col-md-6"><label class="form-label">कारण *</label><input class="form-control" name="reason" maxlength="1000" minlength="3" required value="'+esc(doc?.reason || '')+'" placeholder="जैसे: भौतिक स्टॉक मिलान"></div></div>' +
            '<div><label class="form-label">आइटम *</label><div data-adjustment-items>'+itemHtml.join('')+'</div><button type="button" class="btn btn-outline-secondary" data-adjustment-item-add><i class="ti ti-plus me-1"></i> एक और आइटम जोड़ें</button></div>' +
            '<div><label class="form-label">टिप्पणी</label><textarea class="form-control" name="notes" rows="2" maxlength="5000">'+esc(doc?.notes || '')+'</textarea></div>' +
            '<div class="alert alert-info mb-0">अभी सेव करने से स्टॉक नहीं बदलेगा। स्टॉक में दर्ज करने पर स्टॉक हिसाब में स्थायी आवक/जावक दर्ज होगी।</div></form>';
        drawerContent.querySelectorAll('[data-adjustment-item]').forEach(row => {
            const isNew = row.querySelector('[name="batch_mode"]').value === 'new_batch';
            row.querySelector('[name="batch_id"]').required = !isNew;
            row.querySelector('[name="unit_cost"]').required = isNew;
            row.querySelector('[name="batch_mode"] [value="new_batch"]').disabled = row.querySelector('[name="adjustment_type"]').value === 'adjustment_out';
        });
        open(doc ? 'स्टॉक एडजस्टमेंट संपादित करें' : 'नया स्टॉक एडजस्टमेंट');
    }

    async function showAdjustment(doc) {
        stockSaveButton?.classList.add('d-none');
        const rows = (doc.items || []).map(item => '<tr><td>'+esc(item.product?.name || '—')+'</td><td>'+esc(item.adjustment_type === 'adjustment_in' ? 'स्टॉक बढ़ाएँ (+)' : 'स्टॉक घटाएँ (−)')+'</td><td>'+esc(item.batch?.batch_code || item.batch_code || '—')+'</td><td class="text-end">'+esc(item.quantity)+'</td><td class="text-end">'+(item.batch?.unit_cost != null ? money(item.batch.unit_cost) : (item.unit_cost != null ? money(item.unit_cost) : '—'))+'</td></tr>');
        drawerContent.innerHTML = '<div class="d-grid gap-3"><div class="d-flex justify-content-between"><div><div class="text-secondary small">दस्तावेज़ नंबर</div><strong>'+esc(doc.document_number)+'</strong></div><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'स्टॉक में दर्ज':'अभी पोस्ट नहीं हुआ')+'</span></div>' +
            '<div class="row g-2"><div class="col-6"><div class="text-secondary small">तारीख</div><strong>'+esc(doc.adjustment_date)+'</strong></div><div class="col-6"><div class="text-secondary small">कारण</div><strong>'+esc(doc.reason)+'</strong></div></div>' +
            table(['उत्पाद','प्रकार','बैच','मात्रा','इकाई लागत'],rows,'कोई आइटम नहीं है।',[3,4]) +
            '<div><div class="text-secondary small">टिप्पणी</div>'+esc(doc.notes || '—')+'</div><div class="text-secondary small">बनाने वाले: '+esc(doc.created_by?.name || '—')+' · स्टॉक में दर्ज करने वाले: '+esc(doc.posted_by?.name || '—')+'</div></div>';
        open('स्टॉक एडजस्टमेंट विवरण');
    }

    async function refresh(kind = null) {
        try {
            const active = kind || root.querySelector('[data-stock-panel]:not(.d-none)')?.dataset.stockPanel || 'purchases';
            if (active === 'purchases') await loadDocuments('purchase');
            else if (active === 'opening') await loadDocuments('opening');
            else if (active === 'adjustments') await loadAdjustments();
            else if (active === 'write-offs') await loadWriteOffs();
            else if (active === 'batches') await loadBatches();
            else if (active === 'movements') await loadMovements();
            else if (active === 'alerts') await loadAlerts();
            else if (active === 'reconciliation') await loadReconciliation();
        } catch(error) { notify(error.message, true); }
    }

    function itemMarkup(item = {}) {
        const options = products.map(p => '<option value="'+p.id+'" '+(Number(p.id)===Number(item.product_id || item.product?.id)?'selected':'')+'>'+esc(p.name)+' ('+esc(p.unit?.name || '')+')</option>').join('');
        const taxFields = currentKind === 'purchase'
            ? '<div class="col-6 col-md-3"><label class="form-label">CGST %</label><input class="form-control" name="cgst_rate" type="number" min="0" max="100" step="0.01" value="'+esc(item.cgst_rate || '0')+'"></div><div class="col-6 col-md-3"><label class="form-label">SGST %</label><input class="form-control" name="sgst_rate" type="number" min="0" max="100" step="0.01" value="'+esc(item.sgst_rate || '0')+'"></div><div class="col-6 col-md-3"><label class="form-label">IGST %</label><input class="form-control" name="igst_rate" type="number" min="0" max="100" step="0.01" value="'+esc(item.igst_rate || '0')+'"></div>'
            : '';
        return '<div class="border rounded p-3 mb-3" data-stock-item><div class="d-flex justify-content-between align-items-center mb-2"><strong>उत्पाद / बैच</strong><button type="button" class="btn btn-sm btn-outline-danger" data-item-remove>हटाएँ</button></div><div class="row g-2"><div class="col-md-6"><label class="form-label">उत्पाद *</label><select class="form-select" name="product_id" required><option value="">उत्पाद चुनें</option>'+options+'</select></div><div class="col-md-6"><label class="form-label">बैच कोड</label><input class="form-control" name="batch_code" maxlength="255" value="'+esc(item.batch_code || '')+'"></div><div class="col-md-4"><label class="form-label">मात्रा *</label><input class="form-control" name="quantity" type="number" min="0.001" step="0.001" required value="'+esc(item.quantity || '')+'"></div><div class="col-md-4"><label class="form-label">'+(currentKind === 'purchase' ? 'बेस रेट (GST से पहले) ₹ *' : 'इकाई लागत (₹) *')+'</label><input class="form-control" name="unit_cost" type="number" min="0" step="0.0001" required value="'+esc(item.unit_cost || '0.0000')+'"></div>'+taxFields+'<div class="col-md-4"><label class="form-label">निर्माण तारीख</label><input class="form-control" name="manufacturing_date" type="date" value="'+esc(item.manufacturing_date || '')+'"></div><div class="col-md-4"><label class="form-label">समाप्ति तारीख</label><input class="form-control" name="expiry_date" type="date" value="'+esc(item.expiry_date || '')+'"></div></div></div>';
    }

    async function loadProducts(term = '', requestId = null) {
        const params = new URLSearchParams({status:'active', pageSize:'100'});
        if (term.trim()) params.set('q', term.trim());
        const response = await fetch(baseApi+'/products?'+params, {credentials:'same-origin', headers:{Accept:'application/json'}});
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'उत्पाद सूची लोड नहीं हो सकी।');
        // Ignore older responses when a newer search has already started.
        if (requestId !== null && requestId !== productSearchRequest) return false;
        products = [...(payload.data || [])];
        const lastPage = Number(payload.meta?.last_page || payload.last_page || 1);
        for (let page = 2; page <= lastPage; page++) {
            params.set('page', String(page));
            const nextResponse = await fetch(baseApi+'/products?'+params, {credentials:'same-origin', headers:{Accept:'application/json'}});
            const nextPayload = await nextResponse.json().catch(() => ({}));
            if (!nextResponse.ok) throw new Error(Object.values(nextPayload.errors || {}).flat()[0] || nextPayload.message || 'उत्पाद सूची लोड नहीं हो सकी।');
            if (requestId !== null && requestId !== productSearchRequest) return false;
            products.push(...(nextPayload.data || []));
        }
        return true;
    }

    async function documentForm(kind, doc = null) {
        await loadSupplierOptions();
        currentKind = kind;
        currentDocument = doc;
        for (const item of (doc?.items || [])) {
            const productId = Number(item.product_id || item.product?.id);
            if (!productId || products.some(product => Number(product.id) === productId)) continue;
            const response = await fetch(baseApi+'/products/'+productId, {credentials:'same-origin', headers:{Accept:'application/json'}});
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || 'दस्तावेज़ का उत्पाद लोड नहीं हो सका।');
            products.push(payload.data || payload);
        }
        const isPurchase = kind === 'purchase';
        const dateName = isPurchase ? 'purchase_date' : 'stock_date';
        const title = isPurchase ? 'खरीद' : 'ओपनिंग स्टॉक';
        const items = doc?.items || [{}];
        const settings = isPurchase && !doc ? (await call('/settings')).data : null;
        // Purchase and Opening Stock use the shared footer action; restore it after a Supplier form hid it.
        stockSaveButton?.classList.remove('d-none');
 
        stockSaveButton?.setAttribute('form', 'inventory-stock-document-form');        drawerContent.innerHTML = '<form id="inventory-stock-document-form" class="d-grid gap-3"><div class="row g-3"><div class="col-md-6"><label class="form-label">'+title+' तारीख *</label><input class="form-control" type="date" name="'+dateName+'" required value="'+esc(doc?.[dateName] || today())+'"></div>'+(isPurchase?'<div class="col-md-6"><label class="form-label">सप्लायर (वैकल्पिक)</label><select class="form-select" name="supplier_id"><option value="">सप्लायर नहीं चुना</option>'+suppliers.map(supplier=>'<option value="'+supplier.id+'" '+(Number(supplier.id)===Number(doc?.supplier?.id)?'selected':'')+'>'+esc(supplier.name)+'</option>').join('')+(doc?.supplier && !suppliers.some(s=>Number(s.id)===Number(doc.supplier.id))?'<option value="'+doc.supplier.id+'" selected>'+esc(doc.supplier.name)+' (निष्क्रिय)</option>':'')+'</select></div>':'')+'</div>'+(isPurchase?'<div class="form-check"><input class="form-check-input" id="purchase-itc-eligible" name="itc_eligible" type="checkbox" '+((doc?.itc_eligible ?? settings?.default_itc_eligible)?'checked':'')+'><label class="form-check-label" for="purchase-itc-eligible">इस Purchase पर GST Input Tax Credit (ITC) मिलता है</label><div class="form-hint">ITC eligible होने पर GST inventory cost में शामिल नहीं होगा।</div></div><div class="row g-2"><div class="col-md-6"><label class="form-label">Supplier Invoice Total (₹)</label><input class="form-control" name="invoice_total" type="number" min="0" step="0.01" value="'+esc(doc?.invoice_total_manual ? doc.invoice_total : '')+'" placeholder="Invoice पर लिखा कुल बिल"></div><div class="col-md-6 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" id="purchase-invoice-total-manual" name="invoice_total_manual" type="checkbox" '+(doc?.invoice_total_manual?'checked':'')+'><label class="form-check-label" for="purchase-invoice-total-manual">Invoice Total manually दर्ज किया है</label></div></div></div>':'')+'<div><label class="form-label" for="stock-product-search">उत्पाद खोजें</label><input class="form-control" id="stock-product-search" type="search" autocomplete="off" placeholder="उत्पाद का नाम, कोड या बारकोड लिखें" data-product-search><div class="form-hint" data-product-search-feedback>नाम, कोड या बारकोड से खोजें; फिर नीचे उत्पाद चयन बॉक्स में परिणाम चुनें।</div></div><div data-stock-items>'+items.map(itemMarkup).join('')+'</div><button type="button" class="btn btn-outline-secondary" data-item-add><i class="ti ti-plus me-1"></i> एक और उत्पाद जोड़ें</button><div><label class="form-label">टिप्पणी</label><textarea class="form-control" name="notes" rows="2">'+esc(doc?.notes || '')+'</textarea></div></form>';
        open(doc ? title+' संपादित करें' : 'नई '+title);
    }

    async function createDocument(kind) {
        await loadProducts();
        await documentForm(kind);
    }

    const groupLabels = {
        status: 'माल देखें', inward: 'माल दर्ज करें', returns: 'वापसी या खराब माल',
        correction: 'स्टॉक मिलाएँ', history: 'माल आने-जाने का पुराना हिसाब',
    };
    const sectionLabels = {
        batches: 'उपलब्ध माल', alerts: 'कम या एक्सपायरी वाला माल',
        purchases: 'खरीद का रिकॉर्ड', opening: 'पहले से रखा माल',
        'supplier-returns': 'सप्लायर को माल लौटाएँ', 'write-offs': 'खराब या एक्सपायरी माल',
        reconciliation: 'माल की गिनती मिलाएँ', adjustments: 'मात्रा में सुधार दर्ज करें',
        movements: 'माल आने-जाने का पुराना हिसाब',
    };
    const groupSections = {
        status: ['batches', 'alerts'],
        inward: ['purchases', 'opening'],
        returns: ['supplier-returns', 'write-offs'],
        correction: ['reconciliation', 'adjustments'],
        history: ['movements'],
    };
    const chooser = root.querySelector('[data-stock-chooser]');
    const mainOptions = root.querySelector('[data-stock-main-options]');
    const submenu = root.querySelector('[data-stock-submenu]');
    const submenuTitle = root.querySelector('[data-stock-submenu-title]');
    const returnHome = root.querySelector('[data-stock-return]');
    function updateBreadcrumb(group, section) {
        const breadcrumb = root.querySelector('[data-stock-breadcrumb]');
        if (!breadcrumb) return;
        breadcrumb.innerHTML = '<span>स्टॉक प्रबंधन</span><i class="ti ti-chevron-right" aria-hidden="true"></i><strong>'+groupLabels[group]+'</strong><i class="ti ti-chevron-right" aria-hidden="true"></i><strong>'+sectionLabels[section]+'</strong>';
    }
    function showMainOptions(updateUrl = true) {
        root.querySelector('.inventory-stock-navigation')?.classList.remove('d-none');
        chooser?.classList.remove('d-none');
        mainOptions?.classList.remove('d-none');
        submenu?.classList.add('d-none');
        returnHome?.classList.add('d-none');
        root.querySelectorAll('[data-stock-panel]').forEach(panel => panel.classList.add('d-none'));
        if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.delete('section');
            window.history.pushState({stockChooser:true}, '', url);
        }
    }
    function showGroupOptions(group) {
        const sections = groupSections[group] || [];
        if (sections.length === 1) {
            activateStockSection(sections[0]);
            return;
        }
        mainOptions?.classList.add('d-none');
        submenu?.classList.remove('d-none');
        if (submenuTitle) submenuTitle.textContent = groupLabels[group];
        root.querySelectorAll('[data-stock-group-item]').forEach(item => {
            item.hidden = item.dataset.stockGroupItem !== group;
            item.setAttribute('aria-hidden', item.hidden ? 'true' : 'false');
        });
    }
    function activateStockSection(section, updateUrl = true) {
        const button = root.querySelector('[data-stock-section="'+section+'"]');
        const group = button?.dataset.stockGroupItem;
        if (!button || !group) return;
        root.querySelectorAll('[data-stock-panel]').forEach(panel => panel.classList.toggle('d-none', panel.dataset.stockPanel !== section));
        root.querySelector('.inventory-stock-navigation')?.classList.add('d-none');
        chooser?.classList.add('d-none');
        returnHome?.classList.remove('d-none');
        updateBreadcrumb(group, section);
        if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.set('section', section);
            window.history.pushState({stockSection:section}, '', url);
        }
        refresh(section);
    }
    root.querySelectorAll('[data-stock-group]').forEach(button => button.addEventListener('click', () => showGroupOptions(button.dataset.stockGroup)));
    root.querySelector('[data-stock-menu-back]')?.addEventListener('click', () => {
        mainOptions?.classList.remove('d-none');
        submenu?.classList.add('d-none');
    });
    root.querySelector('[data-stock-return-home]')?.addEventListener('click', () => showMainOptions());
    root.querySelectorAll('[data-stock-section]').forEach(button => button.addEventListener('click', () => activateStockSection(button.dataset.stockSection)));
    window.addEventListener('popstate', () => {
        const section = new URL(window.location.href).searchParams.get('section');
        if (section && root.querySelector('[data-stock-panel="'+section+'"]')) activateStockSection(section, false);
        else showMainOptions(false);
    });

    function setupFilterToggle(panel, selector) {
        const controls = panel.querySelector(selector);
        const content = controls?.closest('[data-stock-filter-content]');
        const header = panel.querySelector('.content-card-header');
        if (!controls || !content || !header || header.querySelector('.inventory-stock-filter-toggle')) return;
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'btn btn-outline-secondary inventory-stock-filter-toggle';
        content.classList.add('inventory-stock-filter-content');
        content.classList.add('d-none');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.innerHTML = '<i class="ti ti-filter me-1" aria-hidden="true"></i> फ़िल्टर दिखाएँ';
        toggle.addEventListener('click', () => {
            const open = content.classList.contains('d-none');
            content.classList.toggle('d-none', !open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.innerHTML = '<i class="ti ti-filter me-1" aria-hidden="true"></i> फ़िल्टर '+(open ? 'छिपाएँ' : 'दिखाएँ');
        });
        (header.querySelector('.inventory-stock-header-actions') || header).append(toggle);
    }
    [
        ['batches', '[data-batch-expiry]'],
        ['purchases', '[data-doc-status]'],
        ['opening', '[data-doc-status]'],
        ['adjustments', '[data-adjustment-status]'],
        ['write-offs', '[data-writeoff-status]'],
        ['supplier-returns', '[data-supplier-return-status]'],
        ['suppliers', '[data-supplier-search]'],
        ['movements', '[data-movement-from]'],
        ['reconciliation', '[data-reconciliation-mismatches]'],
    ].forEach(([name, selector]) => {
        const panel = root.querySelector('[data-stock-panel="'+name+'"]');
        if (panel) setupFilterToggle(panel, selector);
    });
    root.querySelectorAll('[data-stock-create]').forEach(button => button.addEventListener('click', () => createDocument(button.dataset.stockCreate).catch(e=>notify(e.message,true))));

    root.querySelector('[data-adjustment-create]')?.addEventListener('click', () => adjustmentForm().catch(error => notify(error.message, true)));
    root.querySelector('[data-adjustment-status]')?.addEventListener('change', () => loadAdjustments().catch(error => notify(error.message, true)));
    root.querySelector('[data-stock-panel="adjustments"]')?.addEventListener('click', async event => {
        const view = event.target.closest('[data-adjustment-view]');
        const edit = event.target.closest('[data-adjustment-edit]');
        const post = event.target.closest('[data-adjustment-post]');
        try {
            if (view) {
                const payload = await call('/adjustments/'+view.dataset.adjustmentView);
                await showAdjustment(payload.data);
            } else if (edit) {
                const payload = await call('/adjustments/'+edit.dataset.adjustmentEdit);
                await adjustmentForm(payload.data);
            } else if (post) {
                if (!await window.KKConfirm.confirm({title:'स्टॉक सुधार पोस्ट करें?',message:'स्टॉक में दर्ज होने के बाद मात्रा का यह सुधार बदला नहीं जा सकेगा।',confirmLabel:'सुधार पोस्ट करें',variant:'danger'})) return;
                await call('/adjustments/'+post.dataset.adjustmentPost+'/post', {method:'POST', body:'{}'});
                notify('स्टॉक की मात्रा में सुधार दर्ज हो गया।');
                await loadAdjustments();
            }
        } catch (error) { notify(error.message, true); }
    });


    root.querySelector('[data-writeoff-create]')?.addEventListener('click', () => writeOffForm().catch(error => notify(error.message, true)));
    root.querySelector('[data-writeoff-status]')?.addEventListener('change', () => loadWriteOffs().catch(error => notify(error.message, true)));
    root.querySelector('[data-stock-panel="write-offs"]')?.addEventListener('click', async event => {
        const view = event.target.closest('[data-writeoff-view]');
        const edit = event.target.closest('[data-writeoff-edit]');
        const post = event.target.closest('[data-writeoff-post]');
        try {
            if (view) {
                const payload = await call('/write-offs/'+view.dataset.writeoffView);
                await showWriteOff(payload.data);
            } else if (edit) {
                const payload = await call('/write-offs/'+edit.dataset.writeoffEdit);
                await writeOffForm(payload.data);
            } else if (post) {
                if (!await window.KKConfirm.confirm({title:'खराब / समाप्त माल पोस्ट करें?',message:'यह रिकॉर्ड बदल नहीं सकेगा और चुने हुए बैच की उपलब्ध मात्रा घटेगी।',confirmLabel:'Write-off पोस्ट करें',variant:'danger'})) return;
                await call('/write-offs/'+post.dataset.writeoffPost+'/post', {method:'POST', body:'{}'});
                notify('खराब / समाप्त माल स्टॉक में दर्ज हो गया।');
                await loadWriteOffs();
            }
        } catch (error) { notify(error.message, true); }
    });
    root.querySelectorAll('[data-doc-status]').forEach(select => select.addEventListener('change', () => loadDocuments(select.closest('[data-stock-panel]').dataset.stockPanel==='purchases'?'purchase':'opening').catch(e=>notify(e.message,true))));
    root.querySelectorAll('[data-batch-expiry],[data-batch-availability],[data-movement-from],[data-movement-to]').forEach(el => el.addEventListener('change', () => refresh()));
    root.querySelector('[data-reconciliation-mismatches]')?.addEventListener('change', () => refresh('reconciliation'));

    function showDocumentDetails(kind, doc) {
        const isPurchase = kind === 'purchase';
        const dateLabel = isPurchase ? 'खरीद तारीख' : 'ओपनिंग स्टॉक तारीख';
        const date = isPurchase ? doc.purchase_date : doc.stock_date;
        const rows = (doc.items || []).map(item => '<tr><td>'+esc(item.product?.name || '—')+'</td><td>'+esc(item.batch_code || '—')+'</td><td class="text-end">'+esc(item.quantity)+'</td><td class="text-end">'+money(item.unit_cost)+'</td>'+(isPurchase?'<td class="text-end">'+money(item.taxable_amount)+'</td><td class="text-end">'+money(item.cgst_amount)+'</td><td class="text-end">'+money(item.sgst_amount)+'</td><td class="text-end">'+money(item.igst_amount)+'</td>':'')+'<td>'+esc(item.expiry_date || '—')+'</td></tr>');
        stockSaveButton?.classList.add('d-none');
        drawerContent.innerHTML = '<div class="d-grid gap-3"><div class="d-flex justify-content-between align-items-start"><div><div class="text-secondary small">'+esc(dateLabel)+'</div><strong>'+esc(date || '—')+'</strong></div><span class="badge '+(doc.status === 'posted' ? 'bg-success-lt' : 'bg-warning-lt')+'">'+(doc.status === 'posted' ? 'स्टॉक में दर्ज' : 'अधूरा')+'</span></div><div><div class="text-secondary small">दस्तावेज़ नंबर</div><strong>'+esc(doc.document_number)+'</strong></div>'+(isPurchase?'<div><div class="text-secondary small">सप्लायर</div><strong>'+esc(doc.supplier?.name || 'नहीं चुना')+'</strong></div><div class="row g-2"><div class="col-6"><div class="text-secondary small" >इनपुट टैक्स क्रेडिट</div><strong>'+(doc.itc_eligible_snapshot ?? doc.itc_eligible ? 'लागू' : 'लागू नहीं')+'</strong></div><div class="col-6"><div class="text-secondary small" >कर योग्य कुल</div><strong>'+money(doc.taxable_total)+'</strong></div><div class="col-4"><div class="text-secondary small">CGST</div><strong>'+money(doc.cgst_total)+'</strong></div><div class="col-4"><div class="text-secondary small">SGST</div><strong>'+money(doc.sgst_total)+'</strong></div><div class="col-4"><div class="text-secondary small">IGST</div><strong>'+money(doc.igst_total)+'</strong></div><div class="col-12"><div class="text-secondary small" >कुल बिल राशि</div><strong class="fs-2">'+money(doc.invoice_total)+'</strong></div></div>':'')+'<div class="table-responsive">'+table(isPurchase?['उत्पाद','बैच','मात्रा','बेस रेट','Taxable','CGST','SGST','IGST','समाप्ति']:['उत्पाद','बैच','मात्रा','इकाई लागत','समाप्ति'],rows,'इस दस्तावेज़ में कोई आइटम नहीं है।',isPurchase?[2,3,4,5,6,7]:[2,3])+'</div><div><div class="text-secondary small">नोट</div>'+esc(doc.notes || '—')+'</div><div class="text-secondary small">बनाने वाले: '+esc(doc.created_by?.name || '—')+' · स्टॉक में दर्ज करने वाले: '+esc(doc.posted_by?.name || '—')+'</div></div>';
        open((isPurchase ? 'खरीद' : 'ओपनिंग स्टॉक')+' विवरण');
    }

    root.addEventListener('click', async event => {
        const batchRetry = event.target.closest('[data-product-batches-retry]');
        if (batchRetry) {
            const rowId = batchRetry.dataset.productBatchesRetry;
            const toggle = root.querySelector('[data-product-batches-toggle="'+rowId+'"]');
            const content = root.querySelector('[data-product-batches-content="'+rowId+'"]');
            if (toggle && content) {
                content.innerHTML = '<div class="text-secondary small py-2">बैच की जानकारी लोड हो रही है…</div>';
                try {
                    const batches = await fetchProductBatches(toggle.dataset.productId);
                    content.innerHTML = renderBatchDetails(batches);
                    content.dataset.loaded = '1';
                } catch (error) {
                    content.innerHTML = '<div class="text-danger small">'+esc(error.message)+'</div><button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-product-batches-retry="'+rowId+'">दोबारा कोशिश करें</button>';
                }
            }
            return;
        }
        const batchToggle = event.target.closest('[data-product-batches-toggle]');
        if (batchToggle) {
            const rowId = batchToggle.dataset.productBatchesToggle;
            const row = root.querySelector('[data-product-batches-row="'+rowId+'"]');
            const content = root.querySelector('[data-product-batches-content="'+rowId+'"]');
            const expanded = batchToggle.getAttribute('aria-expanded') === 'true';
            const nextExpanded = !expanded;
            row?.classList.toggle('d-none', !nextExpanded);
            root.querySelectorAll('[data-product-batches-toggle="'+rowId+'"]').forEach(trigger => {
                trigger.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
                if (trigger.dataset.batchToggleKind === 'action') {
                    trigger.innerHTML = nextExpanded
                        ? '<i class="ti ti-eye-off me-1" aria-hidden="true"></i> बैच छिपाएँ'
                        : '<i class="ti ti-eye me-1" aria-hidden="true"></i> बैच देखें';
                }
            });
            if (!nextExpanded) return;

            if (content && content.dataset.loaded !== '1') {
                content.innerHTML = '<div class="text-secondary small py-2">बैच की जानकारी लोड हो रही है…</div>';
                try {
                    const batches = await fetchProductBatches(batchToggle.dataset.productId);
                    content.innerHTML = renderBatchDetails(batches);
                    content.dataset.loaded = '1';
                } catch (error) {
                    content.innerHTML = '<div class="text-danger small">'+esc(error.message)+'</div><button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-product-batches-retry="'+rowId+'">दोबारा कोशिश करें</button>';
                }
            }
            return;
        }
        const view = event.target.closest('[data-doc-view]');
        const post = event.target.closest('[data-doc-post]');
        const edit = event.target.closest('[data-doc-edit]');
        try {
            if(view) {
                const kind=view.dataset.kind, type=kind==='purchase'?'purchases':'opening-stocks';
                const payload=await call('/'+type+'/'+view.dataset.docView);
                showDocumentDetails(kind,payload.data);
            }
            if(post) {
                const kind = post.dataset.kind, type = kind==='purchase'?'purchases':'opening-stocks';
                if(!await window.KKConfirm.confirm({title:'स्टॉक दस्तावेज़ पोस्ट करें?',message:'पोस्ट होने के बाद यह दस्तावेज़ बदला नहीं जा सकेगा। जाँच लें कि सभी उत्पाद, बैच और मात्राएँ सही हैं।',confirmLabel:'दस्तावेज़ पोस्ट करें',variant:'danger'})) return;
                await call('/'+type+'/'+post.dataset.docPost+'/post',{method:'POST',body:'{}'});
                notify('दस्तावेज़ स्टॉक में दर्ज हो गया।');
                await loadDocuments(kind);
            }
            if(edit) {
                const kind=edit.dataset.kind, type=kind==='purchase'?'purchases':'opening-stocks';
                await loadProducts();
                const payload=await call('/'+type+'/'+edit.dataset.docEdit);
                await documentForm(kind,payload.data);
            }
        } catch(error) { notify(error.message,true); }
    });

    drawerContent?.addEventListener('input', event => {
        if (!event.target.matches('[data-product-search]')) return;
        const requestId = ++productSearchRequest;
        window.clearTimeout(productSearchTimer);
        const feedback = drawerContent.querySelector('[data-product-search-feedback]');
        if (feedback) feedback.textContent = 'उत्पाद खोजे जा रहे हैं…';
        productSearchTimer = window.setTimeout(async () => {
            try {
                const selected = Array.from(drawerContent.querySelectorAll('[data-stock-item] select[name="product_id"]')).map(select => ({
                    id: select.value,
                    label: select.selectedOptions?.[0]?.textContent?.trim() || '',
                }));
                const loaded = await loadProducts(event.target.value, requestId);
                if (!loaded || requestId !== productSearchRequest) return;
                drawerContent.querySelectorAll('[data-stock-item] select[name="product_id"]').forEach((select, index) => {
                    const current = selected[index];
                    const options = [...products];
                    if (current?.id && !options.some(product => String(product.id) === String(current.id))) {
                        options.push({id: current.id, name: current.label || 'पहले से चुना गया उत्पाद', unit: null, retainedSelection: true});
                    }
                    select.innerHTML = '<option value="">उत्पाद चुनें</option>' + options.map(product => '<option value="'+esc(product.id)+'" '+(String(product.id)===String(current?.id)?'selected':'')+'>'+(product.retainedSelection?esc(product.name):esc(product.name)+' ('+esc(product.unit?.name || '')+')')+'</option>').join('');
                });
                if (feedback) {
                    const count = products.length;
                    feedback.textContent = event.target.value.trim()
                        ? (count ? `${count} उत्पाद मिले। नीचे चयन बॉक्स से उत्पाद चुनें।` : 'कोई उत्पाद नहीं मिला। नाम, कोड या बारकोड जाँचें।')
                        : `${count} सक्रिय उत्पाद उपलब्ध हैं। नीचे चयन बॉक्स से उत्पाद चुनें।`;
                }
            } catch(error) {
                if (requestId === productSearchRequest) {
                    if (feedback) feedback.textContent = 'उत्पाद खोज नहीं हो सकी। कृपया दोबारा प्रयास करें।';
                    notify(error.message, true);
                }
            }
        }, 250);
    });

    drawerContent?.addEventListener('change', async event => {

        const writeOffRow = event.target.closest('[data-writeoff-item]');
        if (writeOffRow && event.target.matches('[name="product_id"]')) {
            try {
                const batches = await writeOffBatches(event.target.value);
                writeOffRow.querySelector('[name="batch_id"]').innerHTML = '<option value="">बैच चुनें</option>'+batches.map(batch => '<option value="'+batch.id+'">'+esc(batch.batch_code || ('बैच #'+batch.id))+' · बचा '+esc(batch.remaining_qty)+' · समाप्ति '+esc(batch.expiry_date || 'नहीं')+'</option>').join('');
            } catch (error) { notify(error.message, true); }
            return;
        }
        const row = event.target.closest('[data-adjustment-item]');
        if (!row) return;
        if (event.target.matches('[name="adjustment_type"]')) {
            const mode = row.querySelector('[name="batch_mode"]');
            if (event.target.value === 'adjustment_out') mode.value = 'existing_batch';
            mode.querySelector('[value="new_batch"]').disabled = event.target.value === 'adjustment_out';
            const isNew = mode.value === 'new_batch';
            row.querySelectorAll('[data-adjustment-existing-batch]').forEach(el => el.hidden = isNew);
            row.querySelectorAll('[data-adjustment-new-batch]').forEach(el => el.hidden = !isNew);
            row.querySelector('[name="batch_id"]').required = !isNew;
            row.querySelector('[name="unit_cost"]').required = isNew;
        }
        if (event.target.matches('[name="batch_mode"]')) {
            const isNew = event.target.value === 'new_batch';
            const type = row.querySelector('[name="adjustment_type"]').value;
            if (isNew && type === 'adjustment_out') {
                event.target.value = 'existing_batch';
                notify('स्टॉक घटाने के लिए मौजूदा बैच चुनना आवश्यक है।', true);
                return;
            }
            row.querySelectorAll('[data-adjustment-existing-batch]').forEach(el => el.hidden = isNew);
            row.querySelectorAll('[data-adjustment-new-batch]').forEach(el => el.hidden = !isNew);
            row.querySelector('[name="batch_id"]').required = !isNew;
            row.querySelector('[name="unit_cost"]').required = isNew;
        }
        if (event.target.matches('[name="product_id"]')) {
            const productId = event.target.value;
            const batchSelect = row.querySelector('[name="batch_id"]');
            if (!batchSelect) return;
            try {
                const batches = await adjustmentBatches(productId);
                batchSelect.innerHTML = '<option value="">बैच चुनें</option>'+batches.map(batch => '<option value="'+batch.id+'">'+esc(batch.batch_code || ('बैच #'+batch.id))+' · बचा '+esc(batch.remaining_qty)+' · लागत ₹'+esc(batch.unit_cost)+'</option>').join('');
            } catch (error) { notify(error.message, true); }
        }
    });

    drawerContent?.addEventListener('click', event => {
        if(event.target.closest('[data-item-add]')) drawerContent.querySelector('[data-stock-items]').insertAdjacentHTML('beforeend',itemMarkup());
        if(event.target.closest('[data-writeoff-item-add]')) writeOffItemMarkup().then(html => drawerContent.querySelector('[data-writeoff-items]').insertAdjacentHTML('beforeend', html)).catch(error => notify(error.message, true));
        if(event.target.closest('[data-writeoff-item-remove]')) {
            const rows = drawerContent.querySelectorAll('[data-writeoff-item]');
            if (rows.length > 1) event.target.closest('[data-writeoff-item]').remove();
            else notify('कम-से-कम एक आइटम आवश्यक है।', true);
        }
        if(event.target.closest('[data-adjustment-item-add]')) adjustmentItemMarkup().then(html => drawerContent.querySelector('[data-adjustment-items]').insertAdjacentHTML('beforeend', html)).catch(error => notify(error.message, true));
        if(event.target.closest('[data-adjustment-item-remove]')) {
            const rows = drawerContent.querySelectorAll('[data-adjustment-item]');
            if (rows.length > 1) event.target.closest('[data-adjustment-item]').remove();
            else notify('कम-से-कम एक आइटम आवश्यक है।', true);
        }
        if(event.target.closest('[data-item-remove]')) {
            const items=drawerContent.querySelectorAll('[data-stock-item]');
            if(items.length>1) event.target.closest('[data-stock-item]').remove();
            else notify('कम-से-कम एक उत्पाद आवश्यक है।',true);
        }
    });

    document.addEventListener('submit', async event => {
        const writeOffFormElement = event.target.closest('#inventory-writeoff-form');
        if (writeOffFormElement) {
            event.preventDefault();
            const button = drawer?.querySelector('[data-stock-save]');
            if (button) button.disabled = true;
            try {
                const data = {
                    write_off_date: writeOffFormElement.elements.write_off_date.value,
                    notes: writeOffFormElement.elements.notes.value || null,
                    items: Array.from(writeOffFormElement.querySelectorAll('[data-writeoff-item]')).map(row => ({
                        product_id: Number(row.querySelector('[name="product_id"]').value),
                        batch_id: Number(row.querySelector('[name="batch_id"]').value),
                        write_off_type: row.querySelector('[name="write_off_type"]').value,
                        quantity: row.querySelector('[name="quantity"]').value,
                        reason: row.querySelector('[name="reason"]').value.trim(),
                    })),
                };
                const editing = Boolean(currentDocument);
                await call('/write-offs'+(editing?'/'+currentDocument.id:''), {method:editing?'PUT':'POST', body:JSON.stringify(data)});
                close();
                notify(editing?'खराब / समाप्त माल का अधूरा रिकॉर्ड अपडेट हो गया।':'खराब / समाप्त माल का रिकॉर्ड अभी सेव हो गया है।');
                currentDocument = null;
                await loadWriteOffs();
            } catch (error) { notify(error.message, true); }
            finally { if (button) button.disabled = false; }
            return;
        }
        const adjustmentFormElement = event.target.closest('#inventory-adjustment-form');
        if (adjustmentFormElement) {
            event.preventDefault();
            const button = drawer?.querySelector('[data-stock-save]');
            if (button) button.disabled = true;
            try {
                const data = {
                    adjustment_date: adjustmentFormElement.elements.adjustment_date.value,
                    reason: adjustmentFormElement.elements.reason.value.trim(),
                    notes: adjustmentFormElement.elements.notes.value || null,
                    items: Array.from(adjustmentFormElement.querySelectorAll('[data-adjustment-item]')).map(row => {
                        const type = row.querySelector('[name="adjustment_type"]').value;
                        const mode = row.querySelector('[name="batch_mode"]').value;
                        const item = {
                            product_id: Number(row.querySelector('[name="product_id"]').value),
                            adjustment_type: type,
                            batch_mode: mode,
                            quantity: row.querySelector('[name="quantity"]').value,
                        };
                        if (mode === 'new_batch') {
                            item.batch_code = row.querySelector('[name="batch_code"]').value || null;
                            item.unit_cost = row.querySelector('[name="unit_cost"]').value;
                            item.manufacturing_date = row.querySelector('[name="manufacturing_date"]').value || null;
                            item.expiry_date = row.querySelector('[name="expiry_date"]').value || null;
                        } else {
                            item.batch_id = Number(row.querySelector('[name="batch_id"]').value);
                        }
                        return item;
                    }),
                };
                const editing = Boolean(currentDocument);
                await call('/adjustments'+(editing?'/'+currentDocument.id:''), {method:editing?'PUT':'POST', body:JSON.stringify(data)});
                close();
                notify(editing?'स्टॉक मात्रा सुधार का अधूरा रिकॉर्ड अपडेट हो गया।':'स्टॉक मात्रा सुधार का रिकॉर्ड अभी सेव हो गया है।');
                currentDocument = null;
                await loadAdjustments();
            } catch (error) { notify(error.message, true); }
            finally { if (button) button.disabled = false; }
            return;
        }
        const form=event.target.closest('#inventory-stock-document-form');
        if(!form) return;
        event.preventDefault();
        const button=drawer?.querySelector('[data-stock-save]');
        if(button) button.disabled=true;
        try {
            const dateName=currentKind==='purchase'?'purchase_date':'stock_date';
            const data={[dateName]:form.elements.namedItem(dateName).value,notes:form.elements.namedItem('notes').value,items:Array.from(form.querySelectorAll('[data-stock-item]')).map(row=>({
                product_id:Number(row.querySelector('[name="product_id"]').value),
                batch_code:row.querySelector('[name="batch_code"]').value || null,
                quantity:row.querySelector('[name="quantity"]').value,
                unit_cost:row.querySelector('[name="unit_cost"]').value,
                ...(currentKind==='purchase'?{
                    cgst_rate:row.querySelector('[name="cgst_rate"]').value || '0',
                    sgst_rate:row.querySelector('[name="sgst_rate"]').value || '0',
                    igst_rate:row.querySelector('[name="igst_rate"]').value || '0',
                }:{}),
                manufacturing_date:row.querySelector('[name="manufacturing_date"]').value || null,
                expiry_date:row.querySelector('[name="expiry_date"]').value || null,
            }))};
            if(currentKind==='purchase') {
                data.itc_eligible = form.elements.namedItem('itc_eligible').checked;
                data.invoice_total_manual = form.elements.namedItem('invoice_total_manual').checked;
                const invoiceTotal = form.elements.namedItem('invoice_total').value;
                if(data.invoice_total_manual && invoiceTotal !== '') data.invoice_total = invoiceTotal;
                if(form.elements.namedItem('supplier_id')?.value) data.supplier_id=Number(form.elements.namedItem('supplier_id').value);
            }
            const type=currentKind==='purchase'?'purchases':'opening-stocks';
            const editing=Boolean(currentDocument);
            await call('/'+type+(editing?'/'+currentDocument.id:''),{method:editing?'PUT':'POST',body:JSON.stringify(data)});
            close();
            notify(editing?'अधूरा दस्तावेज़ अपडेट हो गया।':'दस्तावेज़ अभी सेव हो गया है।');
            await loadDocuments(currentKind);
        } catch(error) { notify(error.message,true); }
        finally { if(button) button.disabled=false; }
    });

    const initialSection = new URL(window.location.href).searchParams.get('section');
    if (initialSection && root.querySelector('[data-stock-panel="'+initialSection+'"]')) {
        activateStockSection(initialSection, false);
    } else {
        showMainOptions(false);
    }
}
