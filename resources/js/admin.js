import './confirmation-dialog.js';

const initializeAdminMenu = () => {
    const toggle = document.getElementById('adminMenuToggle');
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('adminSidebarBackdrop');

    if (!toggle || !sidebar || !backdrop || toggle.dataset.menuReady === 'true') return;
    toggle.dataset.menuReady = 'true';

    const setOpen = (open) => {
        const isMobile = window.matchMedia('(max-width: 767px)').matches;
        const shouldOpen = Boolean(open && isMobile);

        document.body.classList.toggle('admin-menu-open', shouldOpen);
        toggle.setAttribute('aria-expanded', String(shouldOpen));
        toggle.setAttribute('aria-label', shouldOpen ? 'मेन्यू बंद करें' : 'मेन्यू खोलें');
        backdrop.hidden = !shouldOpen;

        const icon = toggle.querySelector('i');
        if (icon) {
            icon.classList.toggle('ti-x', shouldOpen);
            icon.classList.toggle('ti-menu-2', !shouldOpen);
        }

        if (!shouldOpen && document.activeElement === backdrop) toggle.focus();
    };

    toggle.addEventListener('click', (event) => {
        event.preventDefault();
        setOpen(toggle.getAttribute('aria-expanded') !== 'true');
    });
    backdrop.addEventListener('click', () => setOpen(false));
    sidebar.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setOpen(false)));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') setOpen(false);
    });
    window.addEventListener('resize', () => {
        if (!window.matchMedia('(max-width: 767px)').matches) setOpen(false);
    });

    setOpen(false);
};

const initializeAdminAutoFilters = () => {
    const form = document.querySelector('[data-admin-auto-filters]');
    if (!form || form.dataset.autoFiltersReady === 'true') return;
    form.dataset.autoFiltersReady = 'true';

    const search = form.querySelector('input[name="search"]');
    const status = form.querySelector('select[name="status"]');
    let timer;
    let composing = false;
    let lastSubmitted = new URLSearchParams(window.location.search).toString();

    const submit = () => {
        window.clearTimeout(timer);
        const params = new URLSearchParams(new FormData(form));
        const nextQuery = params.toString();
        if (nextQuery === lastSubmitted) return;
        lastSubmitted = nextQuery;
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else form.submit();
    };

    const scheduleSearch = (delay = 450) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(submit, delay);
    };

    if (search) {
        search.addEventListener('compositionstart', () => {
            composing = true;
            window.clearTimeout(timer);
        });
        search.addEventListener('compositionend', () => {
            composing = false;
            scheduleSearch(150);
        });
        search.addEventListener('input', () => {
            if (!composing) scheduleSearch();
        });
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !composing) {
                event.preventDefault();
                submit();
            }
        });
    }

    if (status) status.addEventListener('change', submit);
    form.addEventListener('submit', () => window.clearTimeout(timer));
};

const initializeAdmin = () => {
    initializeAdminMenu();
    initializeAdminAutoFilters();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeAdmin, { once: true });
} else {
    initializeAdmin();
}
