<!doctype html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Platform Admin') · Kisan Khata</title>
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="admin-shell">
    @yield('body')
    <div class="kk-confirmation-backdrop" data-kk-confirmation hidden>
        <section class="kk-confirmation-dialog" role="dialog" aria-modal="true" aria-labelledby="kk-global-confirm-title" aria-describedby="kk-global-confirm-message">
            <header class="kk-confirmation-header">
                <span class="kk-confirmation-icon" aria-hidden="true"><i class="ti ti-clipboard-check"></i></span>
                <div><h2 id="kk-global-confirm-title" data-kk-confirm-title>कार्रवाई की पुष्टि करें</h2><p>कृपया विवरण जाँच लें</p></div>
            </header>
            <div class="kk-confirmation-body">
                <p id="kk-global-confirm-message" data-kk-confirm-message>क्या आप आगे बढ़ना चाहते हैं?</p>
                <ul class="kk-confirmation-details" data-kk-confirm-details hidden></ul>
            </div>
            <footer class="kk-confirmation-footer">
                <button type="button" class="btn btn-outline-secondary" data-kk-confirm-cancel>वापस जाएँ</button>
                <button type="button" class="btn btn-primary" data-kk-confirm-accept>हाँ, आगे बढ़ें</button>
            </footer>
        </section>
    </div>

</body>
</html>
