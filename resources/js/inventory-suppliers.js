const root = document.querySelector('[data-inventory-suppliers]');

if (root) {
    const api = '/api/v1/inventory';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const canManage = root.dataset.canManage === '1';
    const desktopList = root.querySelector('[data-supplier-table]');
    const mobileList = root.querySelector('[data-supplier-mobile-list]');
    const drawer = document.querySelector('#supplier-action-drawer')?.closest('.kk-drawer-root');
    const drawerContent = drawer?.querySelector('[data-supplier-drawer-content]');
    let editingId = null;
    let searchTimer = null;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);
    const notify = (message, error = false) => window.dispatchEvent(new CustomEvent('kk-toast:show', {
        detail: { message, variant: error ? 'error' : 'success' },
    }));
    const openDrawer = (title) => drawer?.dispatchEvent(new CustomEvent('kk-drawer:open', { detail: { title } }));
    const closeDrawer = () => drawer?.dispatchEvent(new CustomEvent('kk-drawer:close'));

    async function request(path, options = {}) {
        const response = await fetch(api + path, {
            credentials: 'same-origin',
            ...options,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                ...(options.headers || {}),
            },
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'अनुरोध पूरा नहीं हो सका।');
        }
        return payload;
    }

    function renderRows(suppliers) {
        if (!suppliers.length) {
            const empty = '<div class="supplier-empty-state"><i class="ti ti-truck" aria-hidden="true"></i><strong>कोई सप्लायर नहीं मिला</strong><span>खोज या स्थिति बदलकर देखें।</span></div>';
            desktopList.innerHTML = empty;
            mobileList.innerHTML = empty;
            return;
        }

        const rows = suppliers.map((supplier) => '<tr>'
            + '<td><strong>' + escapeHtml(supplier.name) + '</strong></td>'
            + '<td><span class="supplier-status-pill ' + (supplier.is_active ? 'is-active' : 'is-inactive') + '">' + (supplier.is_active ? 'सक्रिय' : 'निष्क्रिय') + '</span></td>'
            + '<td class="text-end">' + (canManage ? actionButtons(supplier) : '—') + '</td></tr>').join('');
        desktopList.innerHTML = '<div class="table-responsive"><table class="table table-vcenter supplier-table"><thead><tr><th>सप्लायर का नाम</th><th>स्थिति</th><th class="text-end">कार्रवाई</th></tr></thead><tbody>' + rows + '</tbody></table></div>';

        mobileList.innerHTML = suppliers.map((supplier) => '<article class="supplier-mobile-card">'
            + '<div class="supplier-mobile-main"><strong>' + escapeHtml(supplier.name) + '</strong>'
            + '<span class="supplier-status-pill ' + (supplier.is_active ? 'is-active' : 'is-inactive') + '">' + (supplier.is_active ? 'सक्रिय' : 'निष्क्रिय') + '</span></div>'
            + (canManage ? '<div class="supplier-mobile-actions">' + actionButtons(supplier) + '</div>' : '')
            + '</article>').join('');
    }

    function actionButtons(supplier) {
        return '<div class="supplier-actions">'
            + '<button type="button" class="btn btn-outline-secondary supplier-action-button" data-supplier-edit="' + supplier.id + '" data-supplier-name="' + escapeHtml(supplier.name) + '"><i class="ti ti-edit" aria-hidden="true"></i><span>संपादित करें</span></button>'
            + '<button type="button" class="btn btn-outline-secondary supplier-action-button" data-supplier-toggle="' + supplier.id + '" data-active="' + (supplier.is_active ? '1' : '0') + '">' + (supplier.is_active ? '<i class="ti ti-player-pause" aria-hidden="true"></i><span>बंद करें</span>' : '<i class="ti ti-player-play" aria-hidden="true"></i><span>चालू करें</span>') + '</button>'
            + '</div>';
    }

    async function loadSuppliers() {
        const params = new URLSearchParams({ status: root.querySelector('[data-supplier-status]').value });
        const term = root.querySelector('[data-supplier-search]').value.trim();
        if (term) params.set('q', term);
        desktopList.setAttribute('aria-busy', 'true');
        mobileList.setAttribute('aria-busy', 'true');
        try {
            const payload = await request('/suppliers?' + params);
            renderRows(payload.data || []);
        } finally {
            desktopList.removeAttribute('aria-busy');
            mobileList.removeAttribute('aria-busy');
        }
    }

    function openSupplierForm(id = null, name = '') {
        editingId = id;
        drawerContent.innerHTML = '<form id="supplier-drawer-form" class="supplier-drawer-form">'
            + '<div class="supplier-drawer-intro"><span class="supplier-drawer-icon"><i class="ti ti-truck" aria-hidden="true"></i></span><p>सप्लायर का नाम दर्ज करें। इसे खरीद का रिकॉर्ड बनाते समय चुना जा सकेगा।</p></div>'
            + '<div class="mb-3"><label class="form-label" for="supplier-drawer-name">सप्लायर का नाम <span class="text-danger">*</span></label>'
            + '<input class="form-control supplier-name-input" id="supplier-drawer-name" name="name" maxlength="160" required autocomplete="organization" value="' + escapeHtml(name) + '" placeholder="जैसे: शर्मा ट्रेडर्स"></div>'
            + '<button class="btn btn-primary supplier-drawer-submit" type="submit"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i> ' + (id ? 'बदलाव सेव करें' : 'सप्लायर सेव करें') + '</button>'
            + '</form>';
        openDrawer(id ? 'सप्लायर संपादित करें' : 'नया सप्लायर');
        window.setTimeout(() => drawerContent.querySelector('input[name="name"]')?.focus(), 100);
    }

    root.querySelector('[data-supplier-add]')?.addEventListener('click', () => openSupplierForm());
    root.querySelector('[data-supplier-search]').addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => loadSuppliers().catch((error) => notify(error.message, true)), 250);
    });
    root.querySelector('[data-supplier-status]').addEventListener('change', () => loadSuppliers().catch((error) => notify(error.message, true)));
    drawer?.querySelector('[data-supplier-drawer-close]')?.addEventListener('click', closeDrawer);

    [desktopList, mobileList].forEach((list) => list.addEventListener('click', async (event) => {
        const edit = event.target.closest('[data-supplier-edit]');
        const toggle = event.target.closest('[data-supplier-toggle]');
        if (edit) {
            openSupplierForm(Number(edit.dataset.supplierEdit), edit.dataset.supplierName || '');
            return;
        }
        if (!toggle) return;
        const active = toggle.dataset.active === '1';
        toggle.disabled = true;
        try {
            await request('/suppliers/' + toggle.dataset.supplierToggle + '/' + (active ? 'deactivate' : 'activate'), {
                method: 'POST', body: '{}',
            });
            await loadSuppliers();
            notify(active ? 'सप्लायर निष्क्रिय कर दिया गया।' : 'सप्लायर सक्रिय कर दिया गया।');
        } catch (error) {
            notify(error.message, true);
            toggle.disabled = false;
        }
    }));

    drawerContent?.addEventListener('submit', async (event) => {
        const form = event.target.closest('#supplier-drawer-form');
        if (!form) return;
        event.preventDefault();
        event.stopPropagation();
        const name = form.elements.name.value.trim();
        if (!name) return;
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
            const wasEditing = Boolean(editingId);
            await request(wasEditing ? '/suppliers/' + editingId : '/suppliers', {
                method: wasEditing ? 'PATCH' : 'POST',
                body: JSON.stringify({ name }),
            });
            closeDrawer();
            await loadSuppliers();
            notify(wasEditing ? 'सप्लायर अपडेट हो गया।' : 'सप्लायर जोड़ दिया गया।');
        } catch (error) {
            notify(error.message, true);
            submit.disabled = false;
        }
    });

    loadSuppliers().catch((error) => notify(error.message, true));
}
