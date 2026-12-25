const root = document.querySelector('[data-inventory-suppliers]');

if (root) {
    const api = '/api/v1/inventory';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const canManage = root.dataset.canManage === '1';
    const editor = root.querySelector('[data-supplier-editor]');
    const form = root.querySelector('[data-supplier-form]');
    const table = root.querySelector('[data-supplier-table]');
    let editingId = null;
    let searchTimer = null;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);
    const notify = (message, error = false) => window.dispatchEvent(new CustomEvent('kk-toast:show', {
        detail: { message, variant: error ? 'error' : 'success' },
    }));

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
            table.innerHTML = '<div class="p-4 text-secondary">कोई रिकॉर्ड नहीं मिला।</div>';
            return;
        }
        const rows = suppliers.map((supplier) => '<tr>'
            + '<td data-label="सप्लायर का नाम"><strong>' + escapeHtml(supplier.name) + '</strong></td>'
            + '<td data-label="स्थिति">' + (supplier.is_active ? 'सक्रिय' : 'निष्क्रिय') + '</td>'
            + '<td data-label="कार्रवाई" class="text-end">' + (canManage
                ? '<button type="button" class="btn btn-sm btn-outline-secondary me-1" data-supplier-edit="' + supplier.id + '" data-supplier-name="' + escapeHtml(supplier.name) + '">संपादित</button>'
                    + '<button type="button" class="btn btn-sm btn-outline-secondary" data-supplier-toggle="' + supplier.id + '" data-active="' + (supplier.is_active ? '1' : '0') + '">' + (supplier.is_active ? 'बंद करें' : 'चालू करें') + '</button>'
                : '—') + '</td></tr>').join('');
        table.innerHTML = '<div class="inventory-stock-table"><table class="table table-vcenter card-table"><thead><tr><th>सप्लायर का नाम</th><th>स्थिति</th><th class="text-end">कार्रवाई</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
    }

    async function loadSuppliers() {
        const params = new URLSearchParams({ status: root.querySelector('[data-supplier-status]').value });
        const term = root.querySelector('[data-supplier-search]').value.trim();
        if (term) params.set('q', term);
        table.setAttribute('aria-busy', 'true');
        try {
            const payload = await request('/suppliers?' + params);
            renderRows(payload.data || []);
        } finally {
            table.removeAttribute('aria-busy');
        }
    }

    function closeEditor() {
        editingId = null;
        form.reset();
        editor.hidden = true;
    }

    function openEditor(id = null, name = '') {
        editingId = id;
        form.elements.name.value = name;
        editor.querySelector('[data-supplier-editor-title]').textContent = id ? 'सप्लायर संपादित करें' : 'नया सप्लायर';
        editor.hidden = false;
        form.elements.name.focus();
    }

    root.querySelector('[data-supplier-add]')?.addEventListener('click', () => openEditor());
    root.querySelector('[data-supplier-cancel]').addEventListener('click', closeEditor);
    root.querySelector('[data-supplier-search]').addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => loadSuppliers().catch((error) => notify(error.message, true)), 250);
    });
    root.querySelector('[data-supplier-status]').addEventListener('change', () => loadSuppliers().catch((error) => notify(error.message, true)));

    table.addEventListener('click', async (event) => {
        const edit = event.target.closest('[data-supplier-edit]');
        const toggle = event.target.closest('[data-supplier-toggle]');
        if (edit) {
            openEditor(Number(edit.dataset.supplierEdit), edit.dataset.supplierName || '');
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
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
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
            closeEditor();
            await loadSuppliers();
            notify(wasEditing ? 'सप्लायर अपडेट हो गया।' : 'सप्लायर जोड़ दिया गया।');
        } catch (error) {
            notify(error.message, true);
        } finally {
            submit.disabled = false;
        }
    });

    loadSuppliers().catch((error) => notify(error.message, true));
}
