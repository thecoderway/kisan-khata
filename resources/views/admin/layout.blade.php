<!doctype html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Platform Admin') · Kisan Khata</title>
    @vite(['resources/css/admin.css'])
</head>
<body class="admin-shell">
    @yield('body')
    <script>
        (() => {
            const initAdminInteractions = () => {
                const toggle = document.getElementById('adminMenuToggle');
                const sidebar = document.getElementById('adminSidebar');
                const backdrop = document.getElementById('adminSidebarBackdrop');

                if (toggle && sidebar && backdrop && !toggle.dataset.menuReady) {
                    toggle.dataset.menuReady = 'true';
                    const closeMenu = () => {
                        document.body.classList.remove('admin-menu-open');
                        toggle.setAttribute('aria-expanded', 'false');
                        toggle.setAttribute('aria-label', 'मेन्यू खोलें');
                        const icon = toggle.querySelector('i');
                        if (icon) {
                            icon.classList.remove('ti-x');
                            icon.classList.add('ti-menu-2');
                        }
                        backdrop.hidden = true;
                    };
                    const openMenu = () => {
                        backdrop.hidden = false;
                        document.body.classList.add('admin-menu-open');
                        toggle.setAttribute('aria-expanded', 'true');
                        toggle.setAttribute('aria-label', 'मेन्यू बंद करें');
                        const icon = toggle.querySelector('i');
                        if (icon) {
                            icon.classList.remove('ti-menu-2');
                            icon.classList.add('ti-x');
                        }
                    };
                    toggle.addEventListener('click', event => {
                        event.preventDefault();
                        if (toggle.getAttribute('aria-expanded') === 'true') closeMenu();
                        else openMenu();
                    });
                    backdrop.addEventListener('click', closeMenu);
                    sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
                    document.addEventListener('keydown', event => {
                        if (event.key === 'Escape') closeMenu();
                    });
                    window.addEventListener('resize', () => {
                        if (window.innerWidth > 767) closeMenu();
                    });
                }

                const filters = document.querySelector('[data-admin-auto-filters]');
                if (filters && !filters.dataset.autoFiltersReady) {
                    filters.dataset.autoFiltersReady = 'true';
                    const search = filters.querySelector('input[name="search"]');
                    const status = filters.querySelector('select[name="status"]');
                    let searchTimer;
                    if (search) {
                        search.addEventListener('input', () => {
                            window.clearTimeout(searchTimer);
                            searchTimer = window.setTimeout(() => filters.requestSubmit(), 450);
                        });
                        search.addEventListener('compositionend', () => {
                            window.clearTimeout(searchTimer);
                            searchTimer = window.setTimeout(() => filters.requestSubmit(), 150);
                        });
                    }
                    if (status) status.addEventListener('change', () => filters.requestSubmit());
                }
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initAdminInteractions, { once: true });
            } else {
                initAdminInteractions();
            }
        })();
    </script>
</body>
</html>