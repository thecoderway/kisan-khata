const root = document.querySelector('[data-inventory-stock-settings]');

if (root) {
    const api = '/api/v1/inventory/settings';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const form = root.querySelector('[data-stock-settings]');
    const submit = form.querySelector('[type="submit"]');
    const notify = (message, error = false) => window.dispatchEvent(new CustomEvent('kk-toast:show', {
        detail: { message, variant: error ? 'error' : 'success' },
    }));

    async function request(options = {}) {
        const response = await fetch(api, {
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

    async function loadSettings() {
        form.setAttribute('aria-busy', 'true');
        try {
            const payload = await request();
            form.elements.default_expiry_alert_days.value = payload.data.default_expiry_alert_days;
            form.elements.default_itc_eligible.checked = Boolean(payload.data.default_itc_eligible);
        } catch (error) {
            notify(error.message, true);
        } finally {
            form.removeAttribute('aria-busy');
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const days = Number(form.elements.default_expiry_alert_days.value);
        const eligible = form.elements.default_itc_eligible.checked;
        submit.disabled = true;
        try {
            await request({
                method: 'PUT',
                body: JSON.stringify({ default_expiry_alert_days: days, default_itc_eligible: eligible }),
            });
            notify('स्टॉक सेटिंग सेव हो गई।');
        } catch (error) {
            notify(error.message, true);
        } finally {
            submit.disabled = false;
        }
    });

    loadSettings();
}
