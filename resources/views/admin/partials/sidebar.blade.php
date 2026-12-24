<aside class="admin-sidebar" id="adminSidebar" aria-label="मुख्य मेन्यू">
    <a class="admin-brand" href="{{ route('admin.shops.index') }}"><span class="admin-brand-mark"><i class="ti ti-leaf"></i></span><span><strong>Kisan Khata</strong><small>Platform Administration</small></span></a>
    <div class="admin-sidebar-label">प्रबंधन</div>
    <nav class="admin-navigation" aria-label="Admin navigation">
        <a href="{{ route('admin.shops.index') }}" class="{{ request()->routeIs('admin.shops.*') ? 'active' : '' }}"><i class="ti ti-building-store"></i><span>दुकानों की सूची</span></a>
        <a href="{{ route('admin.subscription-plans.index') }}" class="{{ request()->routeIs('admin.subscription-plans.*') ? 'active' : '' }}"><i class="ti ti-packages"></i><span>सब्सक्रिप्शन प्लान</span></a>
        <a href="{{ route('admin.subscription-settings.edit') }}" class="{{ request()->routeIs('admin.subscription-settings.*') ? 'active' : '' }}"><i class="ti ti-settings"></i><span>Subscription Settings</span></a>
        <a href="{{ route('admin.payment-settings.edit') }}" class="{{ request()->routeIs('admin.payment-settings.*') ? 'active' : '' }}"><i class="ti ti-credit-card"></i><span>UPI सेटिंग</span></a>
        <a href="{{ route('admin.subscription-payments.index') }}" class="{{ request()->routeIs('admin.subscription-payments.*') ? 'active' : '' }}"><i class="ti ti-receipt"></i><span>UPI भुगतान</span></a>
    </nav>
    <div class="admin-sidebar-foot">
        <p><i class="ti ti-shield-lock me-1"></i> सुरक्षित Admin Session</p>
        <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="btn admin-button admin-button-secondary w-100" type="submit"><i class="ti ti-logout me-1"></i> लॉगआउट</button></form>
    </div>
</aside>
<div class="admin-sidebar-backdrop" id="adminSidebarBackdrop" hidden></div>