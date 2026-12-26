const root = document.querySelector('[data-kk-confirmation]');
if (root && !window.KKConfirm) {
    const title = root.querySelector('[data-kk-confirm-title]');
    const message = root.querySelector('[data-kk-confirm-message]');
    const details = root.querySelector('[data-kk-confirm-details]');
    const confirmButton = root.querySelector('[data-kk-confirm-accept]');
    const cancelButton = root.querySelector('[data-kk-confirm-cancel]');
    let pending = null;
    let previousFocus = null;

    const close = (accepted) => {
        if (!pending) return;
        const resolve = pending;
        pending = null;
        root.hidden = true;
        document.body.classList.remove('kk-confirmation-open');
        if (previousFocus?.isConnected) previousFocus.focus();
        previousFocus = null;
        resolve(accepted);
    };

    window.KKConfirm = {
        confirm(options = {}) {
            if (pending) return Promise.resolve(false);
            title.textContent = options.title || 'कार्रवाई की पुष्टि करें';
            message.textContent = options.message || 'क्या आप आगे बढ़ना चाहते हैं?';
            confirmButton.textContent = options.confirmLabel || 'हाँ, आगे बढ़ें';
            confirmButton.classList.toggle('btn-danger', options.variant === 'danger');
            confirmButton.classList.toggle('btn-primary', options.variant !== 'danger');
            details.replaceChildren();
            (Array.isArray(options.details) ? options.details : []).filter(Boolean).forEach((detail) => {
                const item = document.createElement('li');
                item.textContent = String(detail);
                details.append(item);
            });
            details.hidden = details.childElementCount === 0;
            previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            root.hidden = false;
            document.body.classList.add('kk-confirmation-open');
            return new Promise((resolve) => {
                pending = resolve;
                cancelButton.focus();
            });
        },
    };

    cancelButton.addEventListener('click', () => close(false));
    confirmButton.addEventListener('click', () => close(true));
    root.addEventListener('click', (event) => {
        if (event.target === root) close(false);
    });
    document.addEventListener('keydown', (event) => {
        if (!pending) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close(false);
        } else if (event.key === 'Tab') {
            event.preventDefault();
            (document.activeElement === cancelButton ? confirmButton : cancelButton).focus();
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-kk-confirm]');
        if (!form || form.dataset.kkConfirmApproved === 'true') return;
        event.preventDefault();
        if (form.dataset.kkConfirmPending === 'true') return;
        form.dataset.kkConfirmPending = 'true';
        const accepted = await window.KKConfirm.confirm({
            title: form.dataset.kkConfirmTitle,
            message: form.dataset.kkConfirm,
            confirmLabel: form.dataset.kkConfirmAction || 'हाँ, स्वीकृत करें',
            variant: form.dataset.kkConfirmVariant || 'primary',
            details: form.dataset.kkConfirmDetails ? [form.dataset.kkConfirmDetails] : [],
        });
        delete form.dataset.kkConfirmPending;
        if (!accepted || !form.isConnected) return;
        form.dataset.kkConfirmApproved = 'true';
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else HTMLFormElement.prototype.submit.call(form);
    });
}
