<!doctype html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Kisan Khata') · Kisan Khata</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell" x-data="{ sidebarOpen: false }">
    <div class="app-overlay" x-cloak x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"></div>
    <aside class="app-sidebar" :class="{ 'is-open': sidebarOpen }">
        <a class="app-brand" href="{{ route('dashboard') }}">
            <span class="brand-mark"><i class="ti ti-leaf"></i></span>
            <span><strong>Kisan Khata</strong><small>खेती और व्यापार का हिसाब</small></span>
        </a>
        <div class="sidebar-shop">
            <span class="sidebar-shop-icon"><i class="ti ti-building-store"></i></span>
            <span class="sidebar-shop-details"><small>आपकी दुकान</small><strong>{{ app(\App\Tenancy\CurrentShop::class)->require()->name }}</strong></span>
            @if (auth()->user()->role === \App\Models\User::ROLE_OWNER)
                <a href="{{ route('shop-profile.edit') }}" class="sidebar-shop-edit" aria-label="दुकान की जानकारी संपादित करें" title="दुकान की जानकारी संपादित करें">
                    <i class="ti ti-pencil"></i>
                </a>
            @endif
        </div>
        <nav class="app-navigation" aria-label="मुख्य नेविगेशन" tabindex="0">
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <i class="ti ti-layout-dashboard"></i><span>डैशबोर्ड</span>
            </a>
            <a href="{{ route('customers.index') }}" class="{{ request()->routeIs('customers.*') ? 'active' : '' }}">
                <i class="ti ti-users"></i><span>ग्राहक</span>
            </a>
            <a href="{{ route('financial.workspace', ['section' => 'sales']) }}" class="{{ request()->route('section') === 'sales' ? 'active' : '' }}"><i class="ti ti-receipt"></i><span>बिक्री</span></a>
            <a href="{{ route('financial.workspace', ['section' => 'payments']) }}" class="{{ request()->route('section') === 'payments' ? 'active' : '' }}"><i class="ti ti-cash"></i><span>जमा / भुगतान</span></a>
            <a href="{{ route('inventory.products') }}" class="{{ request()->routeIs('inventory.products') ? 'active' : '' }}">
                <i class="ti ti-packages"></i><span>उत्पाद</span>
            </a>
            <a href="{{ route('inventory.stock') }}" class="{{ request()->routeIs('inventory.stock') ? 'active' : '' }}">
                <i class="ti ti-box-seam"></i><span>स्टॉक प्रबंधन</span>
            </a>
            <a href="{{ route('financial.workspace', ['section' => 'ledger']) }}" class="{{ request()->route('section') === 'ledger' ? 'active' : '' }}"><i class="ti ti-book-2"></i><span>ग्राहक खाता-बही</span></a>
            <a href="{{ route('financial.workspace', ['section' => 'cash-movements']) }}" class="{{ request()->route('section') === 'cash-movements' ? 'active' : '' }}"><i class="ti ti-wallet"></i><span>नकद आवक-जावक</span></a>
            <a href="{{ route('suppliers.index') }}" class="{{ request()->routeIs('suppliers.*') ? 'active' : '' }}">
                <i class="ti ti-truck"></i><span>सप्लायर</span>
            </a>
            <a href="{{ route('inventory.reports') }}" class="{{ request()->routeIs('inventory.reports') ? 'active' : '' }}">
                <i class="ti ti-chart-bar"></i><span>इन्वेंटरी रिपोर्ट</span>
            </a>
            @if (auth()->user()->role === \App\Models\User::ROLE_OWNER)
                <a href="{{ route('financial.workspace', ['section' => 'interest-history']) }}" class="{{ request()->route('section') === 'interest-history' ? 'active' : '' }}"><i class="ti ti-history"></i><span>लेट फीस इतिहास</span></a>
            @endif
            @if (in_array(auth()->user()->role, [\App\Models\User::ROLE_OWNER, \App\Models\User::ROLE_MANAGER], true))
                <a href="{{ route('users.index') }}" class="{{ request()->routeIs('users.index', 'users.create') ? 'active' : '' }}">
                    <i class="ti ti-users"></i><span>{{ auth()->user()->role === \App\Models\User::ROLE_MANAGER ? 'कर्मचारी सूची' : 'स्टाफ प्रबंधन' }}</span>
                </a>
            @endif
            @if (auth()->user()->role === \App\Models\User::ROLE_OWNER)
                <a href="{{ route('financial.workspace', ['section' => 'reconciliation']) }}" class="{{ request()->route('section') === 'reconciliation' ? 'active' : '' }}"><i class="ti ti-scale"></i><span>लेखा मिलान</span></a>
                <a href="{{ route('financial.workspace', ['section' => 'audit']) }}" class="{{ request()->route('section') === 'audit' ? 'active' : '' }}"><i class="ti ti-history"></i><span>वित्तीय ऑडिट</span></a>
                <a href="{{ route('users.audit') }}" class="{{ request()->routeIs('users.audit') ? 'active' : '' }}">
                    <i class="ti ti-history"></i><span>स्टाफ गतिविधि इतिहास</span>
                </a>
            @endif
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-user-settings" x-data="{ settingsOpen: false }">
                <div class="sidebar-user">
                    <span class="user-avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                    <span class="sidebar-user-details"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->role === \App\Models\User::ROLE_OWNER ? 'दुकान मालिक' : (auth()->user()->role === \App\Models\User::ROLE_MANAGER ? 'प्रबंधक' : 'कर्मचारी') }}</small></span>
                    @if (in_array(auth()->user()->role, [\App\Models\User::ROLE_OWNER, \App\Models\User::ROLE_MANAGER], true))
                        <button type="button" class="sidebar-settings-button" aria-label="सेटिंग्स खोलें" :aria-expanded="settingsOpen.toString()" @click.stop="settingsOpen = !settingsOpen">
                            <i class="ti ti-settings"></i>
                        </button>
                        <div class="sidebar-settings-menu" x-cloak x-show="settingsOpen" x-transition.origin.bottom.right @click.outside="settingsOpen = false" @keydown.escape.window="settingsOpen = false">
                            @if (auth()->user()->role === \App\Models\User::ROLE_OWNER)
                                <a href="{{ route('shop-profile.edit') }}" @click="settingsOpen = false; sidebarOpen = false" class="{{ request()->routeIs('shop-profile.*') ? 'active' : '' }}">
                                    <i class="ti ti-building-store"></i><span>दुकान की जानकारी</span>
                                </a>
                                <a href="{{ route('subscription.index') }}" @click="settingsOpen = false; sidebarOpen = false" class="{{ request()->routeIs('subscription.*') ? 'active' : '' }}">
                                    <i class="ti ti-crown"></i><span>सब्सक्रिप्शन और प्लान</span>
                                </a>
                                <a href="{{ route('financial.workspace', ['section' => 'interest']) }}" @click="settingsOpen = false; sidebarOpen = false" class="{{ request()->route('section') === 'interest' ? 'active' : '' }}">
                                    <i class="ti ti-percentage"></i><span>लेट फीस की सेटिंग</span>
                                </a>
                            @endif
                            <a href="{{ route('inventory.categories') }}" @click="settingsOpen = false; sidebarOpen = false" class="{{ request()->routeIs('inventory.categories') ? 'active' : '' }}">
                                <i class="ti ti-category"></i><span>श्रेणियाँ</span>
                            </a>
                            <a href="{{ route('inventory.units') }}" @click="settingsOpen = false; sidebarOpen = false" class="{{ request()->routeIs('inventory.units') ? 'active' : '' }}">
                                <i class="ti ti-scale"></i><span>इकाइयाँ</span>
                            </a>
                            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                                <a href="{{ route('inventory.stock-settings') }}" @click="settingsOpen = false; sidebarOpen = false" class="{{ request()->routeIs('inventory.stock-settings') ? 'active' : '' }}">
                                    <i class="ti ti-box-seam"></i><span>स्टॉक सेटिंग</span>
                                </a>
                            @endcan
                        </div>
                    @endif
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sidebar-logout"><i class="ti ti-logout"></i> लॉगआउट</button>
            </form>
        </div>
    </aside>
    <div class="app-main">
        <header class="app-topbar">
            <button type="button" class="mobile-menu-button" aria-label="मेन्यू खोलें" @click="sidebarOpen = true"><i class="ti ti-menu-2"></i></button>
            <div class="topbar-title">@yield('page-title', 'डैशबोर्ड')</div>
            <div class="topbar-shop">{{ app(\App\Tenancy\CurrentShop::class)->require()->name }}</div>
        </header>
        <main class="app-content">@yield('content')</main>
        <footer class="app-footer">© {{ date('Y') }} Kisan Khata · सरल, सुरक्षित और भरोसेमंद</footer>
    </div>
    <div id="kk-toast-region" class="kk-toast-region" aria-live="polite" aria-atomic="false"></div>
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
    @stack('drawers')
    @stack('scripts')
</body>
</html>
