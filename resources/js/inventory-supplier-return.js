const root = document.querySelector('[data-inventory-stock]');
if (root) {
    const api = '/api/v1/inventory';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const drawer = document.querySelector('#inventory-action-drawer')?.closest('.kk-drawer-root');
    const content = drawer?.querySelector('[data-inventory-drawer-content]');
    const saveButton = drawer?.querySelector('[data-stock-save]');
    const canManage = root.dataset.canManage === '1';
    let suppliers = [];
    let current = null;

    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const notify = (message, error = false) => window.dispatchEvent(new CustomEvent('kk-toast:show', {detail:{message, variant:error?'error':'success'}}));
    const today = () => new Date().toLocaleDateString('en-CA');
    async function call(path, options = {}) {
        const response = await fetch(api + path, {credentials:'same-origin', ...options, headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf,...(options.headers || {})}});
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'अनुरोध पूरा नहीं हो सका।');
        return payload;
    }
    const open = title => drawer?.dispatchEvent(new CustomEvent('kk-drawer:open', {detail:{title,width:'wide'}}));
    const close = () => drawer?.dispatchEvent(new CustomEvent('kk-drawer:close'));
    function table(headers, rows, empty) {
        return rows.length
            ? '<table class="table table-vcenter card-table"><thead><tr>'+headers.map(x=>'<th>'+x+'</th>').join('')+'</tr></thead><tbody>'+rows.join('')+'</tbody></table>'
            : '<div class="p-4 text-secondary">'+empty+'</div>';
    }
    async function loadSuppliers() {
        const payload = await call('/suppliers?status=active&pageSize=100');
        suppliers = payload.data || [];
    }
    async function loadRegister() {
        const panel = root.querySelector('[data-stock-panel="supplier-returns"]');
        const status = panel.querySelector('[data-supplier-return-status]')?.value || 'all';
        const payload = await call('/supplier-returns?status='+encodeURIComponent(status)+'&pageSize=50');
        const rows = (payload.data || []).map(doc => '<tr><td><strong>'+esc(doc.document_number)+'</strong></td><td>'+esc(doc.return_date)+'</td><td>'+esc(doc.supplier?.name || '—')+'</td><td><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'Posted':'Draft')+'</span></td><td class="text-end">'+esc(doc.items_count)+'</td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary me-1" data-supplier-return-view="'+doc.id+'">देखें</button>'+(canManage && doc.status==='draft'?'<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-supplier-return-edit="'+doc.id+'">संपादित</button><button type="button" class="btn btn-sm btn-primary" data-supplier-return-post="'+doc.id+'">Post करें</button>':'')+'</td></tr>');
        panel.querySelector('[data-supplier-return-table]').innerHTML = table(['दस्तावेज़ नंबर','तारीख','सप्लायर','स्थिति','आइटम','कार्रवाई'], rows, 'अभी कोई Supplier Return नहीं है।');
    }
    async function purchaseOptions(supplierId, selectedId = '') {
        if (!supplierId) return '<option value="">पहले सप्लायर चुनें</option>';
        const payload = await call('/purchases?status=posted&pageSize=100');
        const purchases = payload.data || [];
        return '<option value="">Purchase चुनें</option>'+purchases.filter(x=>Number(x.supplier?.id)===Number(supplierId)).map(x=>'<option value="'+x.id+'" '+(Number(x.id)===Number(selectedId)?'selected':'')+'>'+esc(x.document_number)+' · '+esc(x.purchase_date)+'</option>').join('');
    }
    async function itemMarkup(item = {}, supplierId = '') {
        const purchaseId = Number(item.purchase_id || 0);
        let purchaseSelect = await purchaseOptions(supplierId, purchaseId);
        let purchase = null;
        if (purchaseId) purchase = (await call('/purchases/'+purchaseId)).data;
        const items = purchase?.items || [];
        const purchaseItemId = Number(item.purchase_item_id || 0);
        const options = '<option value="">Purchase item चुनें</option>'+items.map(line=>'<option value="'+line.id+'" data-product-id="'+line.product?.id+'" data-batch-id="'+line.batch_id+'" '+(Number(line.id)===purchaseItemId?'selected':'')+'>'+esc(line.product?.name || 'उत्पाद')+' · '+esc(line.batch_code || ('बैच #'+line.batch_id))+' · प्राप्त '+esc(line.quantity)+' '+esc(line.product?.unit || '')+'</option>').join('');
        const chosen = items.find(line=>Number(line.id)===purchaseItemId);
        return '<div class="border rounded p-3 mb-3" data-supplier-return-item>' +
            '<div class="d-flex justify-content-between align-items-center mb-3"><strong>वापसी आइटम</strong><button type="button" class="btn btn-sm btn-outline-danger" data-supplier-return-item-remove>हटाएँ</button></div>' +
            '<div class="row g-3"><div class="col-md-6"><label class="form-label">मूल Purchase *</label><select class="form-select" name="purchase_id" required>'+purchaseSelect+'</select></div>' +
            '<div class="col-md-6"><label class="form-label">Purchase का उत्पाद / बैच *</label><select class="form-select" name="purchase_item_id" required>'+options+'</select></div>' +
            '<div class="col-md-6"><label class="form-label">वापसी मात्रा *</label><input class="form-control" name="quantity" type="number" min="0.001" step="0.001" required value="'+esc(item.quantity || '')+'"></div>' +
            '<div class="col-md-6"><label class="form-label">कारण</label><input class="form-control" name="reason" maxlength="1000" value="'+esc(item.reason || '')+'" placeholder="वापसी का कारण"></div></div>' +
            '<div class="form-hint mt-2" data-supplier-return-item-hint>'+(chosen?'उत्पाद: '+esc(chosen.product?.name)+' · बैच: '+esc(chosen.batch_code || '—')+' · प्राप्त मात्रा: '+esc(chosen.quantity):'केवल चुनी गई Purchase की मूल बैच मात्रा लौटाई जा सकती है।')+'</div></div>';
    }
    async function form(doc = null) {
        current = doc;
        await loadSuppliers();
        const supplierId = Number(doc?.supplier?.id || doc?.supplier_id || 0);
        const supplierOptions = '<option value="">सक्रिय सप्लायर चुनें</option>'+suppliers.map(x=>'<option value="'+x.id+'" '+(Number(x.id)===supplierId?'selected':'')+'>'+esc(x.name)+'</option>').join('');
        const itemRows = [];
        for (const item of (doc?.items || [{}])) itemRows.push(await itemMarkup(item, supplierId));
        saveButton?.classList.remove('d-none');
        saveButton?.setAttribute('form', 'inventory-supplier-return-form');
        saveButton.textContent = 'Draft सेव करें';
        content.innerHTML = '<form id="inventory-supplier-return-form" class="d-grid gap-3">' +
            '<div class="row g-3"><div class="col-md-6"><label class="form-label">सक्रिय सप्लायर *</label><select class="form-select" name="supplier_id" required>'+supplierOptions+'</select><div class="form-hint">नया Return केवल सक्रिय सप्लायर के लिए बनाया जा सकता है।</div></div>' +
            '<div class="col-md-6"><label class="form-label">वापसी तारीख *</label><input class="form-control" type="date" name="return_date" required value="'+esc(doc?.return_date || today())+'"></div></div>' +
            '<div><label class="form-label">Purchase के बैच *</label><div data-supplier-return-items>'+itemRows.join('')+'</div><button type="button" class="btn btn-outline-secondary" data-supplier-return-item-add><i class="ti ti-plus me-1"></i> एक और आइटम जोड़ें</button></div>' +
            '<div><label class="form-label">टिप्पणी</label><textarea class="form-control" name="notes" rows="2" maxlength="5000">'+esc(doc?.notes || '')+'</textarea></div>' +
            '<div class="alert alert-info mb-0">Supplier Return केवल पोस्ट की गई Purchase के मूल बैच से होगा। Post होने पर स्टॉक घटेगा; कोई Supplier payable, payment या Financial Ledger entry नहीं बनेगी।</div></form>';
        open(doc ? 'Supplier Return Draft संपादित करें' : 'नया Supplier Return');
    }
    async function show(doc) {
        saveButton?.classList.add('d-none');
        const rows = (doc.items || []).map(item=>'<tr><td>'+esc(item.product?.name || '—')+'</td><td>'+esc(item.batch?.batch_code || '—')+'</td><td>'+esc(item.quantity)+'</td><td>'+esc(item.reason || '—')+'</td></tr>');
        content.innerHTML = '<div class="d-grid gap-3"><div class="d-flex justify-content-between"><div><div class="text-secondary small">दस्तावेज़ नंबर</div><strong>'+esc(doc.document_number)+'</strong></div><span class="badge '+(doc.status==='posted'?'bg-success-lt':'bg-warning-lt')+'">'+(doc.status==='posted'?'Posted':'Draft')+'</span></div>' +
            '<div><div class="text-secondary small">सप्लायर</div><strong>'+esc(doc.supplier?.name || '—')+'</strong></div><div><div class="text-secondary small">वापसी तारीख</div><strong>'+esc(doc.return_date)+'</strong></div>' +
            table(['उत्पाद','बैच','मात्रा','कारण'],rows,'कोई आइटम नहीं है।')+'<div><div class="text-secondary small">टिप्पणी</div>'+esc(doc.notes || '—')+'</div></div>';
        open('Supplier Return विवरण');
    }
    root.querySelector('[data-stock-panel="supplier-returns"]')?.addEventListener('click', async event => {
        const view=event.target.closest('[data-supplier-return-view]');
        const edit=event.target.closest('[data-supplier-return-edit]');
        const post=event.target.closest('[data-supplier-return-post]');
        try {
            if(view) await show((await call('/supplier-returns/'+view.dataset.supplierReturnView)).data);
            if(edit) await form((await call('/supplier-returns/'+edit.dataset.supplierReturnEdit)).data);
            if(post && await window.KKConfirm.confirm({title:'Supplier Return पोस्ट करें?',message:'पोस्ट करने पर चुने गए मूल Purchase बैच से स्टॉक घटेगा। पोस्ट करने से पहले सप्लायर, उत्पाद और वापसी मात्रा जाँच लें।',confirmLabel:'Return पोस्ट करें',variant:'danger'})) {
                await call('/supplier-returns/'+post.dataset.supplierReturnPost+'/post',{method:'POST',body:JSON.stringify({})});
                notify('Supplier Return Post हो गया।');
                await loadRegister();
            }
        } catch(error) { notify(error.message,true); }
    });
    root.querySelector('[data-supplier-return-create]')?.addEventListener('click',()=>form().catch(error=>notify(error.message,true)));
    root.querySelector('[data-supplier-return-refresh]')?.addEventListener('click',()=>loadRegister().catch(error=>notify(error.message,true)));
    root.querySelector('[data-supplier-return-status]')?.addEventListener('change',()=>loadRegister().catch(error=>notify(error.message,true)));
    root.querySelectorAll('[data-stock-tab="supplier-returns"]').forEach(button=>button.addEventListener('click',()=>loadRegister().catch(error=>notify(error.message,true))));

    content?.addEventListener('change', async event => {
        const formElement=event.target.closest('#inventory-supplier-return-form');
        if(!formElement) return;
        const row=event.target.closest('[data-supplier-return-item]');
        try {
            if(event.target.matches('[name="supplier_id"]')) {
                for(const item of formElement.querySelectorAll('[data-supplier-return-item]')) {
                    item.querySelector('[name="purchase_id"]').innerHTML=await purchaseOptions(event.target.value);
                    item.querySelector('[name="purchase_item_id"]').innerHTML='<option value="">पहले Purchase चुनें</option>';
                    item.querySelector('[data-supplier-return-item-hint]').textContent='केवल चुने गए सप्लायर की पोस्ट की गई Purchase चुनें।';
                }
            } else if(row && event.target.matches('[name="purchase_id"]')) {
                const purchaseId=event.target.value;
                const purchase=purchaseId?(await call('/purchases/'+purchaseId)).data:null;
                row.querySelector('[name="purchase_item_id"]').innerHTML='<option value="">Purchase item चुनें</option>'+(purchase?.items || []).map(line=>'<option value="'+line.id+'" data-product-id="'+line.product?.id+'" data-batch-id="'+line.batch_id+'">'+esc(line.product?.name || 'उत्पाद')+' · '+esc(line.batch_code || ('बैच #'+line.batch_id))+' · प्राप्त '+esc(line.quantity)+'</option>').join('');
                row.querySelector('[data-supplier-return-item-hint]').textContent='Purchase की मूल बैच लाइन चुनें।';
            } else if(row && event.target.matches('[name="purchase_item_id"]')) {
                const purchaseId=row.querySelector('[name="purchase_id"]').value;
                const purchase=(await call('/purchases/'+purchaseId)).data;
                const line=purchase.items.find(x=>Number(x.id)===Number(event.target.value));
                row.querySelector('[data-supplier-return-item-hint]').textContent=line?'उत्पाद: '+line.product?.name+' · बैच: '+(line.batch_code || '—')+' · प्राप्त मात्रा: '+line.quantity:'Purchase की मूल बैच लाइन चुनें।';
            }
        } catch(error) { notify(error.message,true); }
    });
    content?.addEventListener('click', async event => {
        if(event.target.closest('[data-supplier-return-item-add]')) {
            try {
                const supplierId=content.querySelector('[name="supplier_id"]')?.value || '';
                const html=await itemMarkup({},supplierId);
                content.querySelector('[data-supplier-return-items]').insertAdjacentHTML('beforeend',html);
            } catch(error) { notify(error.message,true); }
        }
        if(event.target.closest('[data-supplier-return-item-remove]')) {
            const rows=content.querySelectorAll('[data-supplier-return-item]');
            if(rows.length>1) event.target.closest('[data-supplier-return-item]').remove();
            else notify('कम-से-कम एक आइटम आवश्यक है।',true);
        }
    });
    document.addEventListener('submit', async event => {
        const formElement=event.target.closest('#inventory-supplier-return-form');
        if(!formElement) return;
        event.preventDefault();
        if(!formElement.reportValidity()) return;
        if(saveButton) saveButton.disabled=true;
        try {
            const data={
                supplier_id:Number(formElement.elements.supplier_id.value),
                return_date:formElement.elements.return_date.value,
                notes:formElement.elements.notes.value || null,
                items:Array.from(formElement.querySelectorAll('[data-supplier-return-item]')).map(row=>{
                    const selected=row.querySelector('[name="purchase_item_id"]').selectedOptions[0];
                    return {
                        purchase_id:Number(row.querySelector('[name="purchase_id"]').value),
                        purchase_item_id:Number(selected?.value || 0),
                        product_id:Number(selected?.dataset.productId || 0),
                        batch_id:Number(selected?.dataset.batchId || 0),
                        quantity:row.querySelector('[name="quantity"]').value,
                        reason:row.querySelector('[name="reason"]').value.trim() || null,
                    };
                }),
            };
            // Resolve the selected Purchase Item against its posted Purchase; the server validates every relationship again.
            for(let index=0;index<data.items.length;index++) {
                const purchase=(await call('/purchases/'+data.items[index].purchase_id)).data;
                const line=purchase.items.find(x=>Number(x.id)===data.items[index].purchase_item_id);
                if(!line) throw new Error('चुनी गई Purchase item नहीं मिली।');
                data.items[index].product_id=Number(line.product.id);
                data.items[index].batch_id=Number(line.batch_id);
            }
            const editing=Boolean(current);
            await call('/supplier-returns'+(editing?'/'+current.id:''),{method:editing?'PUT':'POST',body:JSON.stringify(data)});
            current=null;
            close();
            notify(editing?'Supplier Return Draft अपडेट हो गया।':'Supplier Return Draft सेव हो गया।');
            await loadRegister();
        } catch(error) { notify(error.message,true); }
        finally { if(saveButton) saveButton.disabled=false; }
    });
    loadRegister().catch(error=>notify(error.message,true));
}
