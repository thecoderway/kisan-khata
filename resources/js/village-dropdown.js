export function attachVillageDropdown(input, menu) {
    if (!input || !menu || menu.dataset.portalReady === 'true') return () => {};

    const placeholder = document.createComment('customer-village-options');
    menu.parentNode.insertBefore(placeholder, menu);
    menu.classList.remove('position-absolute', 'start-0', 'top-100', 'mt-1', 'w-100');
    menu.hidden = true;
    Object.assign(menu.style, {
        position: 'fixed',
        zIndex: '1300',
        display: 'none',
        boxSizing: 'border-box',
        background: '#fff',
        border: '1px solid #dbe3ec',
        borderRadius: '10px',
        boxShadow: '0 12px 28px rgb(15 23 42 / 18%)',
        maxHeight: '288px',
        overflowY: 'auto',
        overflowX: 'hidden',
        margin: '0',
    });
    menu.dataset.portalReady = 'true';
    document.body.append(menu);

    const position = () => {
        if (menu.hidden || !input.isConnected) return;

        const rect = input.getBoundingClientRect();
        const padding = 8;
        const gap = 5;
        const width = Math.max(0, Math.min(rect.width, window.innerWidth - padding * 2));
        const left = Math.max(padding, Math.min(rect.left, window.innerWidth - width - padding));
        const below = Math.max(0, window.innerHeight - rect.bottom - gap - padding);
        const above = Math.max(0, rect.top - gap - padding);
        const naturalHeight = Math.min(288, Math.max(44, menu.scrollHeight));
        const openAbove = below < naturalHeight && above > below;
        const available = Math.max(44, openAbove ? above : below);
        const height = Math.min(naturalHeight, available);

        menu.style.left = left + 'px';
        menu.style.width = width + 'px';
        menu.style.maxHeight = height + 'px';
        menu.style.top = (openAbove ? rect.top - height - gap : rect.bottom + gap) + 'px';
    };

    const setOpen = (open) => {
        menu.hidden = !open;
        menu.style.display = open ? 'block' : 'none';
        input.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) position();
    };

    window.addEventListener('resize', position);
    window.addEventListener('scroll', position, true);

    setOpen(false);
    setOpen.destroy = () => {
        window.removeEventListener('resize', position);
        window.removeEventListener('scroll', position, true);
        menu.hidden = true;
        menu.style.display = 'none';
        menu.removeAttribute('data-portal-ready');
        if (placeholder.parentNode) {
            placeholder.parentNode.insertBefore(menu, placeholder);
            placeholder.remove();
        } else {
            menu.remove();
        }
    };

    return setOpen;
}
