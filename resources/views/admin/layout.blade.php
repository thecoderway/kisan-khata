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
            const toggle = document.getElementById('adminMenuToggle');
            const sidebar = document.getElementById('adminSidebar');
            const backdrop = document.getElementById('adminSidebarBackdrop');

            if (!toggle || !sidebar || !backdrop) return;

            const closeMenu = () => {
                document.body.classList.remove('admin-menu-open');
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', 'मेन्यू खोलें');
                toggle.querySelector('i')?.classList.replace('ti-x', 'ti-menu-2');
                backdrop.hidden = true;
            };

            const openMenu = () => {
                document.body.classList.add('admin-menu-open');
                toggle.setAttribute('aria-expanded', 'true');
                toggle.setAttribute('aria-label', 'मेन्यू बंद करें');
                toggle.querySelector('i')?.classList.replace('ti-menu-2', 'ti-x');
                backdrop.hidden = false;
            };

            toggle.addEventListener('click', () => {
                toggle.getAttribute('aria-expanded') === 'true' ? closeMenu() : openMenu();
            });
            backdrop.addEventListener('click', closeMenu);
            sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closeMenu();
            });
            window.addEventListener('resize', () => {
                if (window.innerWidth > 767) closeMenu();
            });
        })();
    </script>
</body>
</html>