import { initialiseCustomerSelect } from './customer-filter.js';
const page = document.querySelector('[data-inventory-workspace]');
const root = page?.querySelector('[data-inventory-products]');
if (page) {
    const api = '/api/v1';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const drawer = document.querySelector('#inventory-action-drawer')?.closest('.kk-drawer-root');
    const drawerContent = drawer?.querySelector('[data-inventory-drawer-content]');
    const feedback = page.querySelector('#inventory-feedback');
    const search = document.querySelector('[data-inventory-search]');
    const status = document.querySelector('[data-inventory-status]');
    const canManage = Boolean(page.querySelector('[data-inventory-add-product]'));
    const masterKind = page.dataset.inventoryWorkspace;
    const isMasterPage = ['categories', 'units'].includes(masterKind);
    const masterSearch = page.querySelector('[data-inventory-master-search]');
    const masterStatus = page.querySelector('[data-inventory-master-status]');
    let masterRows = [], masterCurrentPage = 1, masterLastPage = 1, masterTotal = 0, masterPageSize = 20, productTotal = 0;
    let products = [], units = [], categories = [], editing = null, timer, currentPage = 1, pageSize = 20, lastPage = 1;

    function paginationMarkup(page, lastPage, total, perPage, pageAttribute, sizeId, ariaLabel) {
        const first = total === 0 ? 0 : ((page - 1) * perPage) + 1;
        const last = total === 0 ? 0 : Math.min(page * perPage, total);
        const pageItems = [];
        const addPage = number => pageItems.push('<li class="page-item' + (number === page ? ' active' : '') + '"><a class="page-link" href="#" data-' + pageAttribute + '="' + number + '"' + (number === page ? ' aria-current="page"' : '') + '>' + number + '</a></li>');
        const addEllipsis = () => pageItems.push('<li class="page-item disabled" aria-hidden="true"><span class="page-link">…</span></li>');
        if (lastPage <= 7) {
            for (let number = 1; number <= lastPage; number++) addPage(number);
        } else {
            addPage(1);
            if (page > 3) addEllipsis();
            for (let number = Math.max(2, page - 1); number <= Math.min(lastPage - 1, page + 1); number++) addPage(number);
            if (page < lastPage - 2) addEllipsis();
            addPage(lastPage);
        }
        return '<div class="customer-pagination-wrap d-flex flex-wrap align-items-center justify-content-between gap-3">' +
            '<span class="customer-pagination-summary text-secondary small" aria-live="polite">कुल ' + total + ' में से ' + first + '–' + last + ' रिकॉर्ड</span>' +
            '<div class="customer-pagination-controls d-flex flex-wrap align-items-center gap-3">' +
            '<label class="customer-page-size d-flex align-items-center gap-2 text-secondary small"><span>प्रति पृष्ठ पंक्तियाँ</span><select id="' + sizeId + '" class="form-select form-select-sm" aria-label="प्रति पृष्ठ पंक्तियाँ">' +
            [10, 20, 50, 100].map(size => '<option value="' + size + '"' + (size === perPage ? ' selected' : '') + '>' + size + '</option>').join('') +
            '</select></label><nav aria-label="' + ariaLabel + '"><ul class="pagination">' +
            '<li class="page-item' + (page <= 1 ? ' disabled' : '') + '"><a class="page-link" href="#" data-' + pageAttribute + '="' + (page - 1) + '"' + (page <= 1 ? ' aria-disabled="true" tabindex="-1"' : '') + ' aria-label="पिछला पृष्ठ"><i class="ti ti-chevron-left" aria-hidden="true"></i></a></li>' +
            pageItems.join('') +
            '<li class="page-item' + (page >= lastPage ? ' disabled' : '') + '"><a class="page-link" href="#" data-' + pageAttribute + '="' + (page + 1) + '"' + (page >= lastPage ? ' aria-disabled="true" tabindex="-1"' : '') + ' aria-label="अगला पृष्ठ"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></li>' +
            '</ul></nav></div></div>';
    }
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
    const money = v => new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR'}).format(Number(v || 0));
    const formatQuantity = v => new Intl.NumberFormat('en-IN',{maximumFractionDigits:3}).format(Number(v ?? 0));
    const notify = (msg, type='success') => window.dispatchEvent(new CustomEvent('kk-toast:show',{detail:{message:msg,variant:type==='danger'?'error':'success'}}));
    async function call(path, options={}) {
        const response = await fetch(api+path,{credentials:'same-origin',...options,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf,...(options.headers||{})}});
        const payload = await response.json().catch(()=>({}));
        if (!response.ok) { const error=new Error(Object.values(payload.errors||{}).flat()[0] || payload.message || 'अनुरोध पूरा नहीं हो सका।'); error.errors=payload.errors||{}; error.responseMessage=payload.message||''; throw error; }
        return payload;
    }
    const open = title => drawer?.dispatchEvent(new CustomEvent('kk-drawer:open',{detail:{title,width:'wide'}}));
    const close = () => drawer?.dispatchEvent(new CustomEvent('kk-drawer:close'));
    async function fetchAllPages(path) {
        const records = [];
        let pageNumber = 1;
        while (true) {
            const separator = path.includes('?') ? '&' : '?';
            const payload = await call(path + separator + 'pageSize=100&page=' + pageNumber);
            records.push(...(payload.data || []));
            const currentPage = Number(payload.meta?.current_page ?? payload.current_page ?? pageNumber);
            const lastPage = Number(payload.meta?.last_page ?? payload.last_page ?? currentPage);
            if (currentPage >= lastPage) return records;
            pageNumber = currentPage + 1;
        }
    }
    async function masters() {
        const [u,c] = await Promise.all([fetchAllPages('/units?include_inactive=1'),fetchAllPages('/product-categories?status=all')]);
        units=u; categories=c;
    }
    async function load() {
        if (!root) return;
        const params=new URLSearchParams({status:status?.value||'active',pageSize:String(pageSize),page:String(currentPage)});
        if(search?.value.trim()) params.set('q',search.value.trim());
        const payload=await call('/products?'+params);
        products=payload.data||[];
        productTotal=Number(payload.meta?.total ?? payload.total ?? products.length);
        currentPage=payload.meta?.current_page||1; lastPage=payload.meta?.last_page||1;
        render();
    }
    function productActions(p) {
        return canManage
            ? '<div class="inventory-product-actions"><button class="btn btn-sm btn-outline-secondary" data-edit="'+p.id+'">संपादित करें</button><button class="btn btn-sm btn-outline-secondary" data-barcodes="'+p.id+'">बारकोड ('+(p.barcodes||[]).length+')</button><button class="btn btn-sm btn-outline-secondary" data-toggle="'+p.id+'" data-active="'+(p.is_active?'1':'0')+'">'+(p.is_active?'बंद करें':'चालू करें')+'</button></div>'
            : '<span class="text-secondary small">केवल देखने की अनुमति</span>';
    }
    function render() {
        const desktopRows = products.map(p=>'<tr><td><strong>'+esc(p.name)+'</strong><div class="small text-secondary">'+esc(p.category?.name||'बिना श्रेणी')+'</div></td><td>'+esc(p.product_code||'—')+'</td><td class="text-end">'+esc(formatQuantity(p.available_quantity))+'</td><td>'+esc(p.unit?.name||'—')+' <span class="text-secondary small">('+esc(p.unit?.unit_code||'')+')</span></td><td class="text-end">'+money(p.selling_price)+'</td><td><span class="badge '+(p.is_active?'bg-success-lt':'bg-secondary-lt')+'">'+(p.is_active?'सक्रिय':'निष्क्रिय')+'</span></td><td class="text-end">'+productActions(p)+'</td></tr>').join('');
        const mobileCards = products.map(p=>'<article class="inventory-product-card"><div class="inventory-product-card__top"><div class="inventory-product-card__identity"><h3>'+esc(p.name)+'</h3><span>'+esc(p.category?.name||'बिना श्रेणी')+'</span></div><span class="badge '+(p.is_active?'bg-success-lt':'bg-secondary-lt')+'">'+(p.is_active?'सक्रिय':'निष्क्रिय')+'</span></div><div class="inventory-product-card__facts"><div><span>बिक्री मूल्य</span><strong>'+money(p.selling_price)+'</strong></div><div><span>उपलब्ध स्टॉक</span><strong>'+esc(formatQuantity(p.available_quantity))+'</strong></div><div><span>इकाई</span><strong>'+esc(p.unit?.name||'—')+'</strong></div></div>'+(p.product_code?'<div class="inventory-product-card__code">उत्पाद कोड: '+esc(p.product_code)+'</div>':'')+'<div class="inventory-product-card__actions">'+productActions(p)+'</div></article>').join('');
        root.innerHTML = products.length
            ? '<div class="inventory-products-desktop"><table class="table table-vcenter card-table"><thead><tr><th>उत्पाद</th><th>कोड</th><th class="text-end">उपलब्ध स्टॉक</th><th>इकाई</th><th class="text-end">बिक्री मूल्य</th><th>स्थिति</th><th class="text-end">कार्रवाई</th></tr></thead><tbody>'+desktopRows+'</tbody></table></div><div class="inventory-products-mobile">'+mobileCards+'</div>'
            : '<div class="p-4 text-secondary">कोई उत्पाद नहीं मिला। नाम, कोड या बारकोड बदलकर खोजें।</div>';
        root.insertAdjacentHTML('beforeend', paginationMarkup(currentPage, lastPage, productTotal, pageSize, 'page', 'inventory-page-size', 'उत्पादों के पृष्ठ'));
    }
    let barcodeCameraStream = null, barcodeCameraDetector = null, barcodeCameraFrame = null;
    function stopBarcodeCamera() {
        if (barcodeCameraFrame) cancelAnimationFrame(barcodeCameraFrame);
        barcodeCameraFrame = null;
        barcodeCameraStream?.getTracks().forEach(track => track.stop());
        barcodeCameraStream = null;
        barcodeCameraDetector = null;
        const video = drawerContent?.querySelector('[data-barcode-camera-video]');
        if (video) {
            video.srcObject = null;
            video.classList.add('d-none');
        }
        const start = drawerContent?.querySelector('[data-barcode-camera-start]');
        if (start) start.disabled = false;
    }
    async function startBarcodeCamera() {
        const isMobileDevice = navigator.userAgentData?.mobile === true
            || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
        const start = drawerContent?.querySelector('[data-barcode-camera-start]');
        const video = drawerContent?.querySelector('[data-barcode-camera-video]');
        const status = drawerContent?.querySelector('[data-barcode-camera-status]');
        const input = drawerContent?.querySelector('[name="barcode_value"]');
        if (!video || !input) return;
        if (!isMobileDevice) {
            if (status) status.textContent = 'कैमरा स्कैन केवल मोबाइल पर उपलब्ध है। Laptop पर बारकोड मैन्युअल दर्ज करें।';
            return;
        }
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            if (status) status.textContent = 'कैमरा उपयोग करने के लिए HTTPS कनेक्शन आवश्यक है।';
            return;
        }
        if (!('BarcodeDetector' in window) || typeof BarcodeDetector.getSupportedFormats !== 'function') {
            if (status) status.textContent = 'इस ब्राउज़र में कैमरा बारकोड decoding उपलब्ध नहीं है। कृपया नंबर मैन्युअल दर्ज करें।';
            return;
        }
        try {
            const supported = await BarcodeDetector.getSupportedFormats();
            const formats = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'codabar'].filter(format => supported.includes(format));
            if (!formats.length) throw new Error('इस ब्राउज़र में समर्थित बारकोड format उपलब्ध नहीं है।');
            barcodeCameraDetector = new BarcodeDetector({ formats });
            barcodeCameraStream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            });
            video.classList.remove('d-none');
            video.srcObject = barcodeCameraStream;
            await video.play();
            if (start) start.disabled = true;
            if (status) status.textContent = 'बारकोड को कैमरे के सामने रखें। पढ़ने पर नंबर नीचे भर जाएगा; सेव करने के लिए “बारकोड जोड़ें” दबाएँ।';
            const detect = async () => {
                if (!barcodeCameraStream || !barcodeCameraDetector) return;
                if (video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) {
                    try {
                        const results = await barcodeCameraDetector.detect(video);
                        const result = results.find(item => item.rawValue);
                        if (result) {
                            input.value = String(result.rawValue).trim();
                            const symbology = drawerContent.querySelector('[name="symbology"]');
                            const mapped = { ean_8: 'EAN_8', ean_13: 'EAN_13', upc_a: 'UPC_A', code_128: 'CODE_128' };
                            if (symbology && mapped[result.format]) symbology.value = mapped[result.format];
                            if (status) status.textContent = 'बारकोड पढ़ लिया गया है। नंबर जाँचकर “बारकोड जोड़ें” दबाएँ।';
                            stopBarcodeCamera();
                            input.focus();
                            return;
                        }
                    } catch (error) {
                        if (status) status.textContent = 'बारकोड पढ़ने में समस्या: ' + error.message;
                    }
                }
                barcodeCameraFrame = requestAnimationFrame(detect);
            };
            barcodeCameraFrame = requestAnimationFrame(detect);
        } catch (error) {
            stopBarcodeCamera();
            if (status) status.textContent = error.name === 'NotAllowedError'
                ? 'कैमरा अनुमति नहीं मिली। ब्राउज़र सेटिंग में कैमरा अनुमति दें।'
                : 'कैमरा शुरू नहीं हो सका: ' + error.message;
        }
    }
    function barcodeForm(p) {
        stopBarcodeCamera();
        editing = p;
        const footerSave = drawer?.querySelector('[data-inventory-save]');
        if (footerSave) footerSave.style.display = 'none';
        const assigned = (p.barcodes || []).map(b => '<div class="d-flex justify-content-between align-items-center border rounded p-2 mb-2"><span><code>' + esc(b.barcode_value) + '</code> <small class="text-secondary">' + esc(b.symbology || '—') + '</small></span><button type="button" class="btn btn-sm btn-outline-danger" data-remove-barcode="' + b.id + '">हटाएँ</button></div>').join('');
        drawerContent.innerHTML = '<div class="mb-3"><strong>' + esc(p.name) + '</strong><div class="small text-secondary">बारकोड (' + (p.barcodes || []).length + '/100)</div></div><div class="mb-3">' + (assigned || '<p class="text-secondary">अभी कोई बारकोड नहीं है।</p>') + '</div><form id="inventory-barcode-form" class="d-grid gap-3"><div><div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"><label class="form-label mb-0" for="inventory-barcode-value">बारकोड *</label><button class="btn btn-sm btn-outline-primary" type="button" data-barcode-camera-start><i class="ti ti-camera me-1"></i> कैमरे से स्कैन करें</button></div><video class="w-100 rounded d-none" data-barcode-camera-video autoplay muted playsinline></video><div class="form-hint mb-2" data-barcode-camera-status role="status" aria-live="polite">कैमरे से स्कैन करें या नंबर मैन्युअल दर्ज करें।</div><input class="form-control" id="inventory-barcode-value" name="barcode_value" maxlength="255" required autocomplete="off"></div><div><label class="form-label">बारकोड प्रकार</label><select class="form-select" name="symbology"><option value="">निर्धारित नहीं</option><option value="EAN_8">EAN-8</option><option value="EAN_13">EAN-13</option><option value="UPC_A">UPC-A</option><option value="CODE_128">Code 128</option><option value="OTHER">अन्य</option></select></div><button class="btn btn-primary" type="submit">बारकोड जोड़ें</button></form>';
        open('बारकोड प्रबंधन');
    }
    function productForm(p=null) {
        editing=p;
        const footerSave = drawer?.querySelector('[data-inventory-save]');
        if (footerSave) footerSave.style.display = '';
        const categoryOptions=categories.filter(x=>x.is_active || Number(x.id)===Number(p?.category?.id));
        const unitOptions=units.filter(x=>x.is_active || Number(x.id)===Number(p?.unit?.id));
        const categoryLabel=p?.category?.name || '';
        const unitLabel=p?.unit ? p.unit.name+' ('+p.unit.unit_code+')' : '';
        const categoryOptionsMarkup=categoryOptions.map(x=>'<option value="'+esc(x.id)+'" '+(Number(x.id)===Number(p?.category?.id)?'selected':'')+'>'+esc(x.name)+'</option>').join('');
        const unitOptionsMarkup=unitOptions.map(x=>'<option value="'+esc(x.id)+'" data-search="'+esc(x.unit_code)+'" '+(Number(x.id)===Number(p?.unit?.id)?'selected':'')+'>'+esc(x.name+' ('+x.unit_code+')')+'</option>').join('');
        drawerContent.innerHTML='<form id="inventory-entity-form" class="inventory-product-form d-grid gap-3"><section class="inventory-form-section"><h3>मुख्य जानकारी</h3><p>उत्पाद का नाम, बिक्री में इस्तेमाल होने वाली इकाई और कीमत भरें।</p><div><label class="form-label" for="inventory-product-name">उत्पाद का नाम *</label><input class="form-control" id="inventory-product-name" name="name" maxlength="255" required value="'+esc(p?.name||'')+'" autocomplete="off"></div><div><label class="form-label" for="inventory-unit-select">इकाई *</label><select class="form-select" id="inventory-unit-select" name="unit_id" required data-customer-searchable data-customer-search-placeholder="इकाई खोजें या चुनें…" data-customer-search-aria-label="इकाई खोजें या चुनें" data-customer-search-empty-label="कोई इकाई नहीं मिली।" data-customer-search-required-message="कृपया इकाई चुनें।"><option value="">इकाई चुनें</option>'+unitOptionsMarkup+'</select></div><div><label class="form-label" for="inventory-selling-price">बिक्री मूल्य (₹) *</label><input class="form-control" id="inventory-selling-price" type="number" min="0.01" step="0.01" name="selling_price" required value="'+esc(p?.selling_price||'')+'"><div class="form-hint">एक इकाई का बिक्री मूल्य दर्ज करें।</div></div></section><details class="inventory-product-optional"><summary>और जानकारी (वैकल्पिक)</summary><div class="inventory-product-optional__fields"><div><label class="form-label" for="inventory-product-code">उत्पाद कोड</label><input class="form-control" id="inventory-product-code" name="product_code" maxlength="100" value="'+esc(p?.product_code||'')+'"></div><div><label class="form-label" for="inventory-category-select">श्रेणी</label><select class="form-select" id="inventory-category-select" name="category_id" data-customer-searchable data-customer-search-placeholder="श्रेणी खोजें या चुनें…" data-customer-search-aria-label="श्रेणी खोजें या चुनें" data-customer-search-empty-label="कोई श्रेणी नहीं मिली।"><option value="">श्रेणी चुनें</option>'+categoryOptionsMarkup+'</select></div><div><label class="form-label" for="inventory-minimum-stock">कम स्टॉक की चेतावनी (मात्रा)</label><input class="form-control" id="inventory-minimum-stock" type="number" min="0" step="1" name="minimum_stock_qty" value="'+esc(p?.minimum_stock_qty??'')+'"></div><label class="form-check"><input class="form-check-input" type="checkbox" name="expiry_applicable" '+(p?.expiry_applicable?'checked':'')+'><span class="form-check-label">इस उत्पाद की समाप्ति तिथि लागू होती है</span></label><div><label class="form-label" for="inventory-expiry-alert-days">समाप्ति से कितने दिन पहले चेतावनी दें?</label><input class="form-control" id="inventory-expiry-alert-days" type="number" min="1" max="3650" step="1" name="expiry_alert_days" value="'+esc(p?.expiry_alert_days??'')+'"><div class="form-hint">खाली छोड़ने पर दुकान की डिफ़ॉल्ट सेटिंग लागू होगी।</div></div></div></details></form>';
        drawerContent.querySelectorAll('select[data-customer-searchable]').forEach(initialiseCustomerSelect);
        open(p?'उत्पाद संपादित करें':'नया उत्पाद');
    }
    function simpleForm(kind, entity=null) {
        editing=entity;
        const footerSave = drawer?.querySelector('[data-inventory-save]');
        if (footerSave) footerSave.style.display = '';
        if(kind==='category') drawerContent.innerHTML='<form id="inventory-entity-form" data-kind="category" class="inventory-category-form"><div class="inventory-category-form__intro"><strong>'+(entity?'श्रेणी का नाम बदलें':'नई श्रेणी जोड़ें')+'</strong><p>एक ऐसा नाम रखें जिससे आप अपने उत्पाद आसानी से पहचान सकें।</p></div><div><label class="form-label" for="inventory-category-name">श्रेणी का नाम *</label><input class="form-control" id="inventory-category-name" name="name" maxlength="100" autocomplete="off" placeholder="जैसे: किराना, दालें, तेल" required value="'+esc(entity?.name||'')+'"><div class="form-hint">एक ही तरह के उत्पादों को एक श्रेणी में रखें।</div></div></form>';
        if(kind==='unit') drawerContent.innerHTML='<form id="inventory-entity-form" data-kind="unit" class="inventory-unit-form"><div class="inventory-unit-form__intro"><strong>'+(entity?'इकाई की जानकारी बदलें':'नई इकाई जोड़ें')+'</strong><p>इकाई से तय होता है कि उत्पाद किलो, लीटर, पीस या किसी दूसरी माप में बेचा जाएगा।</p></div><div><label class="form-label" for="inventory-unit-name">इकाई का नाम (हिंदी) *</label><input class="form-control" id="inventory-unit-name" name="name" maxlength="100" autocomplete="off" placeholder="जैसे: किलो, लीटर, नग" required value="'+esc(entity?.name||'')+'"><div class="form-hint">दुकान में बोला जाने वाला आसान नाम लिखें।</div></div><div><label class="form-label" for="inventory-unit-code">छोटा कोड *</label><input class="form-control" id="inventory-unit-code" name="unit_code" maxlength="32" autocomplete="off" placeholder="जैसे: kg, ltr, pcs" required value="'+esc(entity?.unit_code||'')+'" '+(entity?.is_standard?'readonly':'')+'><div class="form-hint">यह कोड उत्पाद में इकाई पहचानने के काम आता है।</div></div><div><label class="form-label" for="inventory-unit-group">इकाई किसकी है?</label><select class="form-select" id="inventory-unit-group" name="unit_group"><option value="custom" '+((entity?.unit_group||'custom')==='custom'?'selected':'')+'>अन्य</option><option value="mass" '+(entity?.unit_group==='mass'?'selected':'')+'>वजन</option><option value="volume" '+(entity?.unit_group==='volume'?'selected':'')+'>तरल / मात्रा</option><option value="length" '+(entity?.unit_group==='length'?'selected':'')+'>लंबाई</option><option value="area" '+(entity?.unit_group==='area'?'selected':'')+'>क्षेत्रफल</option><option value="count" '+(entity?.unit_group==='count'?'selected':'')+'>गिनती</option><option value="packaging" '+(entity?.unit_group==='packaging'?'selected':'')+'>पैकिंग</option><option value="agriculture" '+(entity?.unit_group==='agriculture'?'selected':'')+'>कृषि</option></select><div class="form-hint">उदाहरण: किलो = वजन, लीटर = तरल / मात्रा, नग = गिनती।</div></div></form>';
        open(entity?(kind==='unit'?'इकाई संपादित करें':'श्रेणी संपादित करें'):(kind==='unit'?'नई इकाई':'नई श्रेणी'));
    }
    function renderMasterTables() {
        const target = page.querySelector(masterKind === 'categories' ? '[data-inventory-categories]' : '[data-inventory-units]');
        if (!target) return;
        const isCategories = masterKind === 'categories';
        const unitGroupLabels = {custom:'अन्य',mass:'वजन',volume:'तरल / मात्रा',length:'लंबाई',area:'क्षेत्रफल',count:'गिनती',packaging:'पैकिंग',agriculture:'कृषि'};
        const desktopRows = isCategories
            ? masterRows.map(x => '<tr><td><strong>'+esc(x.name)+'</strong></td><td><span class="badge '+(x.is_active?'bg-success-lt':'bg-secondary-lt')+'">'+(x.is_active?'सक्रिय':'निष्क्रिय')+'</span></td><td class="text-end"><div class="inventory-product-actions"><button class="btn btn-sm btn-outline-secondary" data-edit-cat="'+x.id+'">नाम बदलें</button><button class="btn btn-sm btn-outline-secondary" data-cat="'+x.id+'" data-active="'+(x.is_active?'1':'0')+'">'+(x.is_active?'निष्क्रिय करें':'फिर से चालू करें')+'</button></div></td></tr>').join('')
            : masterRows.map(x => '<tr><td><strong>'+esc(x.name)+'</strong></td><td>'+esc(x.unit_code)+'</td><td>'+esc(unitGroupLabels[x.unit_group] || 'अन्य')+'</td><td><span class="badge '+(x.is_active?'bg-success-lt':'bg-secondary-lt')+'">'+(x.is_active?'चालू':'बंद')+'</span></td><td class="text-end"><div class="inventory-product-actions"><button class="btn btn-sm btn-outline-secondary" data-edit-unit="'+x.id+'">बदलें</button><button class="btn btn-sm btn-outline-secondary" data-unit="'+x.id+'" data-active="'+(x.is_active?'1':'0')+'">'+(x.is_active?'बंद करें':'चालू करें')+'</button></div></td></tr>').join('');
        const headers = isCategories ? '<th>श्रेणी</th><th>स्थिति</th><th class="text-end">कार्रवाई</th>' : '<th>इकाई</th><th>कोड</th><th>समूह</th><th>स्थिति</th><th class="text-end">कार्रवाई</th>';
        const mobileCards = masterRows.map(x => isCategories
            ? '<article class="inventory-master-card inventory-category-card"><div class="inventory-category-card__heading"><strong>'+esc(x.name)+'</strong><span class="badge '+(x.is_active?'bg-success-lt':'bg-secondary-lt')+'">'+(x.is_active?'सक्रिय':'निष्क्रिय')+'</span></div><div class="inventory-product-actions"><button class="btn btn-outline-secondary" data-edit-cat="'+x.id+'">नाम बदलें</button><button class="btn btn-outline-secondary" data-cat="'+x.id+'" data-active="'+(x.is_active?'1':'0')+'">'+(x.is_active?'निष्क्रिय करें':'फिर से चालू करें')+'</button></div></article>'
            : '<article class="inventory-master-card"><div><strong>'+esc(x.name)+'</strong><span class="badge '+(x.is_active?'bg-success-lt':'bg-secondary-lt')+'">'+(x.is_active?'चालू':'बंद')+'</span></div><dl><div><dt>कोड</dt><dd>'+esc(x.unit_code)+'</dd></div><div><dt>इकाई का प्रकार</dt><dd>'+esc(unitGroupLabels[x.unit_group] || 'अन्य')+'</dd></div></dl><div class="inventory-product-actions"><button class="btn btn-outline-secondary" data-edit-unit="'+x.id+'">बदलें</button><button class="btn btn-outline-secondary" data-unit="'+x.id+'" data-active="'+(x.is_active?'1':'0')+'">'+(x.is_active?'बंद करें':'चालू करें')+'</button></div></article>').join('');
        target.innerHTML = (masterRows.length
            ? '<div class="inventory-master-desktop"><table class="table table-vcenter card-table"><thead><tr>'+headers+'</tr></thead><tbody>'+desktopRows+'</tbody></table></div><div class="inventory-master-mobile">'+mobileCards+'</div>'
            : '<div class="p-4 text-center text-secondary">कोई रिकॉर्ड नहीं मिला।</div>') + paginationMarkup(masterCurrentPage, masterLastPage, masterTotal, masterPageSize, 'master-page', 'inventory-master-page-size', 'मास्टर रिकॉर्ड के पृष्ठ');
    }
    async function loadMasterDirectory() {
        const params = new URLSearchParams({status:masterStatus?.value || 'active', pageSize:String(masterPageSize), page:String(masterCurrentPage)});
        if (masterSearch?.value.trim()) params.set('q', masterSearch.value.trim());
        const payload = await call((masterKind === 'categories' ? '/product-categories?' : '/units?') + params);
        masterRows = payload.data || [];
        masterTotal = Number(payload.meta?.total ?? payload.total ?? masterRows.length);
        masterCurrentPage = payload.meta?.current_page || payload.current_page || 1;
        masterLastPage = payload.meta?.last_page || payload.last_page || 1;
        renderMasterTables();
    }
    async function refresh() { try { await masters(); if(root) await load(); if(isMasterPage) await loadMasterDirectory(); } catch(e) { notify(e.message,'danger'); } }
    page.querySelector('[data-inventory-add-product]')?.addEventListener('click',()=>productForm());
    page.querySelector('[data-inventory-add-category]')?.addEventListener('click',()=>simpleForm('category'));
    page.querySelector('[data-inventory-add-unit]')?.addEventListener('click',()=>simpleForm('unit'));
    status?.addEventListener('change',()=>{currentPage=1;load();});
    search?.addEventListener('input',()=>{currentPage=1;clearTimeout(timer);timer=setTimeout(load,250);});
    masterStatus?.addEventListener('change',()=>{masterCurrentPage=1;loadMasterDirectory().catch(e=>notify(e.message,'danger'));});
    masterSearch?.addEventListener('input',()=>{masterCurrentPage=1;clearTimeout(timer);timer=setTimeout(()=>loadMasterDirectory().catch(e=>notify(e.message,'danger')),250);});
    page.addEventListener('change',e=>{if(e.target.id==='inventory-master-page-size'){masterPageSize=Number(e.target.value);masterCurrentPage=1;loadMasterDirectory().catch(err=>notify(err.message,'danger'));}});
    page.addEventListener('click',e=>{const b=e.target.closest('[data-master-page]');if(!b)return;e.preventDefault();if(b.closest('.page-item')?.classList.contains('disabled'))return;masterCurrentPage=Math.max(1,Math.min(masterLastPage,Number(b.dataset.masterPage)));loadMasterDirectory().catch(err=>notify(err.message,'danger'));});
    root?.addEventListener('change',e=>{if(e.target.id==='inventory-page-size'){pageSize=Number(e.target.value);currentPage=1;load();}});
    root?.addEventListener('click',e=>{const b=e.target.closest('[data-page]');if(!b)return;e.preventDefault();if(b.closest('.page-item')?.classList.contains('disabled'))return;currentPage=Math.max(1,Math.min(lastPage,Number(b.dataset.page)));load();});
    root?.addEventListener('click',async e=>{
        const edit=e.target.closest('[data-edit]');
        const toggle=e.target.closest('[data-toggle]');
        const barcodes=e.target.closest('[data-barcodes]');
        try {
            if(edit){await masters();productForm(products.find(p=>Number(p.id)===Number(edit.dataset.edit))||null);}
            if(barcodes){const product=products.find(p=>Number(p.id)===Number(barcodes.dataset.barcodes));if(product)barcodeForm(product);}
            if(toggle){const active=toggle.dataset.active==='1';await call('/products/'+toggle.dataset.toggle+'/'+(active?'deactivate':'activate'),{method:'POST',body:'{}'});await refresh();}
        }catch(err){notify(err.message,'danger');}
    });
    document.addEventListener('submit',async e=>{
        const barcodeFormElement=e.target.closest('#inventory-barcode-form');
        if(barcodeFormElement){
            e.preventDefault();
            const data=Object.fromEntries(new FormData(barcodeFormElement).entries());
            try{
                await call('/products/'+editing.id+'/barcodes',{method:'POST',body:JSON.stringify(data)});
                const payload=await call('/products/'+editing.id);
                const updated=payload.data||payload;
                products=products.map(p=>Number(p.id)===Number(updated.id)?updated:p);
                barcodeForm(updated);await load();notify('बारकोड जोड़ दिया गया।');
            }catch(err){notify(err.message,'danger');}
            return;
        }
        const form=e.target.closest('#inventory-entity-form');if(!form)return;
        e.preventDefault();
        const button=drawer?.querySelector('[data-inventory-save]');if(button)button.disabled=true;
        try {
            const data=Object.fromEntries(new FormData(form).entries());
            const kind=form.dataset.kind||'product';
            if(kind==='product'){
                data.category_id=data.category_id||null;
                data.unit_id=Number(data.unit_id);
                data.minimum_stock_qty=data.minimum_stock_qty===''?null:Number(data.minimum_stock_qty);
                data.expiry_applicable=form.elements.expiry_applicable.checked;
                data.expiry_alert_days=data.expiry_alert_days===''?null:Number(data.expiry_alert_days);
                await call(editing?'/products/'+editing.id:'/products',{method:editing?'PATCH':'POST',body:JSON.stringify(data)});
            } else if(kind==='category') await call(editing?'/product-categories/'+editing.id:'/product-categories',{method:editing?'PATCH':'POST',body:JSON.stringify(data)});
            else if(kind==='unit') await call(editing?'/units/'+editing.id:'/units',{method:editing?'PATCH':'POST',body:JSON.stringify(data)});
            close();notify('जानकारी सफलतापूर्वक सेव हो गई।');await refresh();
        }catch(err){
            const old=drawerContent?.querySelector('[data-inventory-form-error]'); old?.remove();
            if(drawerContent){const alert=document.createElement('div');alert.className='alert alert-danger';alert.setAttribute('role','alert');alert.dataset.inventoryFormError='';alert.textContent=err.message;form.prepend(alert);}
            notify(err.message,'danger');
        }
        finally{if(button)button.disabled=false;}
    });
    drawer?.addEventListener('click', e => {
        if (e.target.closest('[data-barcode-camera-start]')) {
            e.preventDefault();
            startBarcodeCamera();
        }
    });
    drawer?.addEventListener('kk-drawer:close', stopBarcodeCamera);
    window.addEventListener('pagehide', stopBarcodeCamera);
    drawer?.addEventListener('click',async e=>{
        const button=e.target.closest('[data-remove-barcode]');
        if(!button || !editing)return;
        try{
            await call('/products/'+editing.id+'/barcodes/'+button.dataset.removeBarcode,{method:'DELETE'});
            const payload=await call('/products/'+editing.id);
            const updated=payload.data||payload;
            products=products.map(p=>Number(p.id)===Number(updated.id)?updated:p);
            barcodeForm(updated);await load();notify('बारकोड हटा दिया गया।');
        }catch(err){notify(err.message,'danger');}
    });
    page.querySelector('[data-inventory-categories]')?.addEventListener('click',async e=>{
        const edit=e.target.closest('[data-edit-cat]');if(edit){simpleForm('category',masterRows.find(x=>Number(x.id)===Number(edit.dataset.editCat)) || null);return;}
        const b=e.target.closest('[data-cat]');if(!b)return;
        try{const active=b.dataset.active==='1';await call('/product-categories/'+b.dataset.cat+'/'+(active?'deactivate':'activate'),{method:'POST',body:'{}'});notify(active?'श्रेणी बंद कर दी गई।':'श्रेणी चालू कर दी गई।');await refresh();}catch(err){notify(err.message,'danger');}
    });
    page.querySelector('[data-inventory-units]')?.addEventListener('click',async e=>{
        const edit=e.target.closest('[data-edit-unit]');if(edit){simpleForm('unit',units.find(x=>Number(x.id)===Number(edit.dataset.editUnit)));return;}
        const b=e.target.closest('[data-unit]');if(!b)return;
        try{const active=b.dataset.active==='1';await call('/units/'+b.dataset.unit+'/'+(active?'deactivate':'activate'),{method:'POST',body:'{}'});notify(active?'इकाई बंद कर दी गई।':'इकाई चालू कर दी गई।');await refresh();}catch(err){notify(err.message,'danger');}
    });
    refresh();
}
