@extends('layouts.app')

@section('title', 'स्टॉक प्रबंधन')
@section('page-title', 'स्टॉक प्रबंधन')

@section('content')
<div data-inventory-stock data-can-manage="{{ auth()->user()->can('create', App\Modules\Inventory\Domain\Models\Product::class) ? '1' : '0' }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · STOCK CONTROL</span>
            <h1>स्टॉक प्रबंधन</h1>
            <p>ओपनिंग स्टॉक, खरीद, बैच, स्टॉक हिसाब और चेतावनियाँ देखें।</p>
        </div>
        <a href="{{ route('inventory.products') }}" class="btn btn-outline-secondary"><i class="ti ti-package me-1"></i> उत्पाद</a>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3" role="tablist" aria-label="स्टॉक प्रबंधन अनुभाग">
        <button class="btn btn-primary" type="button" data-stock-tab="purchases">खरीद</button>
        <button class="btn btn-outline-secondary" type="button" data-stock-tab="opening">ओपनिंग स्टॉक</button>
        <button class="btn btn-outline-secondary" type="button" data-stock-tab="suppliers">सप्लायर</button>
        <button class="btn btn-outline-secondary" type="button" data-stock-tab="batches">बैच / उपलब्ध स्टॉक</button>
        <button class="btn btn-outline-secondary" type="button" data-stock-tab="movements">स्टॉक हिसाब</button>
        <button class="btn btn-outline-secondary" type="button" data-stock-tab="alerts">चेतावनियाँ</button>
        <button class="btn btn-outline-secondary" type="button" data-stock-tab="reconciliation">स्टॉक मिलान</button>
        @can('create', App\Modules\Inventory\Domain\Models\Product::class)
            <button class="btn btn-outline-secondary" type="button" data-stock-tab="settings">सेटिंग</button>
        @endcan
    </div>

    <div id="stock-feedback" class="mb-3" role="status" aria-live="polite"></div>
    <section class="content-card" data-stock-panel="purchases">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">खरीद रजिस्टर</h2><p class="text-secondary mb-0 small">Draft खरीद को Post करने पर ही स्टॉक बढ़ेगा।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-stock-create="purchase"><i class="ti ti-plus me-1"></i> नई खरीद</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2"><select class="form-select" style="max-width:180px" data-doc-status><option value="all">सभी स्थितियाँ</option><option value="draft">Draft</option><option value="posted">Posted</option></select><button class="btn btn-outline-secondary" data-stock-refresh type="button">रीफ्रेश</button></div>
        <div class="table-responsive" data-stock-documents></div>
    </section>

    <section class="content-card d-none" data-stock-panel="opening">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">ओपनिंग स्टॉक रजिस्टर</h2><p class="text-secondary mb-0 small">हर Product-Batch का Opening Stock केवल एक बार दर्ज करें।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-stock-create="opening"><i class="ti ti-plus me-1"></i> ओपनिंग स्टॉक दर्ज करें</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2"><select class="form-select" style="max-width:180px" data-doc-status><option value="all">सभी स्थितियाँ</option><option value="draft">Draft</option><option value="posted">Posted</option></select><button class="btn btn-outline-secondary" data-stock-refresh type="button">रीफ्रेश</button></div>
        <div class="table-responsive" data-stock-documents></div>
    </section>

    <section class="content-card d-none" data-stock-panel="suppliers">
        <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h3 mb-0">सप्लायर</h2><p class="text-secondary mb-0 small">खरीद में वैकल्पिक सप्लायर का रिकॉर्ड रखें।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button type="button" class="btn btn-primary" data-supplier-add><i class="ti ti-plus me-1"></i> नया सप्लायर</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2"><input class="form-control" style="max-width:320px" type="search" placeholder="सप्लायर खोजें" data-supplier-search><select class="form-select" style="max-width:180px" data-supplier-status><option value="active">सक्रिय</option><option value="inactive">निष्क्रिय</option><option value="all">सभी</option></select></div>
        <div class="table-responsive" data-stock-suppliers></div>
    </section>

    <section class="content-card d-none" data-stock-panel="batches">
        <div class="content-card-header"><h2 class="h3 mb-0">बैच और उपलब्ध स्टॉक</h2></div>
        <div class="p-3 d-flex flex-wrap gap-2"><select class="form-select" style="max-width:180px" data-batch-expiry><option value="active">समाप्त नहीं हुए</option><option value="expired">समाप्त</option><option value="expiring">समाप्ति नज़दीक</option><option value="all">सभी</option></select><select class="form-select" style="max-width:180px" data-batch-availability><option value="available">स्टॉक उपलब्ध</option><option value="all">सभी बैच</option></select><button class="btn btn-outline-secondary" data-stock-refresh type="button">रीफ्रेश</button></div>
        <div class="p-3 pb-0" data-product-stock-summary></div>
        <div class="table-responsive" data-stock-batches></div>
    </section>

    <section class="content-card d-none" data-stock-panel="movements">
        <div class="content-card-header"><h2 class="h3 mb-0">अपरिवर्तनीय स्टॉक हिसाब</h2></div>
        <div class="p-3 d-flex flex-wrap gap-2"><input class="form-control" type="date" data-movement-from style="max-width:180px"><input class="form-control" type="date" data-movement-to style="max-width:180px"><button class="btn btn-outline-secondary" data-stock-refresh type="button">रीफ्रेश</button></div>
        <div class="table-responsive" data-stock-movements></div>
    </section>

    <section class="content-card d-none" data-stock-panel="alerts">
        <div class="content-card-header"><h2 class="h3 mb-0">स्टॉक चेतावनियाँ</h2></div>
        <div class="p-3" data-stock-alerts></div>
    </section>

    <section class="content-card d-none" data-stock-panel="reconciliation">
        <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h3 mb-0">स्टॉक मिलान</h2><p class="small text-secondary mb-0">स्टॉक हिसाब और उपलब्ध मात्रा का मिलान करें।</p></div>
            <label class="form-check"><input class="form-check-input" type="checkbox" data-reconciliation-mismatches><span class="form-check-label">केवल अंतर दिखाएँ</span></label>
        </div>
        <div class="p-3" data-stock-reconciliation></div>
    </section>

    <section class="content-card d-none" data-stock-panel="settings">
        <div class="content-card-header"><h2 class="h3 mb-0">इन्वेंटरी सेटिंग</h2></div>
        <form class="p-3 d-flex flex-wrap align-items-end gap-3" data-stock-settings>
            <div><label class="form-label" for="stock-expiry-days">समाप्ति चेतावनी (दिन)</label><input class="form-control" id="stock-expiry-days" name="default_expiry_alert_days" type="number" min="1" max="3650" step="1" required></div><div class="form-check mb-2"><input class="form-check-input" id="stock-itc-default" name="default_itc_eligible" type="checkbox" value="1"><label class="form-check-label" for="stock-itc-default">डिफ़ॉल्ट रूप से GST Input Tax Credit (ITC) मिलता है</label></div>
            <button class="btn btn-primary" type="submit">सेव करें</button>
            <span class="form-hint">डिफ़ॉल्ट 30 दिन है। Product की custom setting इसे override कर सकती है। Purchase पर ITC की स्थिति बदली जा सकती है।</span>
        </form>
    </section>
</div>
@endsection

@push('drawers')
<x-ui.action-drawer id="inventory-action-drawer" title="स्टॉक दस्तावेज़" width="wide">
    <div data-inventory-drawer-content></div>
    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-drawer-close>बंद करें</button>
        <button type="submit" form="inventory-stock-document-form" class="btn btn-primary" data-stock-save>Draft सेव करें</button>
    </x-slot:footer>
</x-ui.action-drawer>
@endpush
