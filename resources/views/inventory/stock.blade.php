@extends('layouts.app')

@php
    $standaloneStockSection = request('section');
    $standaloneStockSection = in_array($standaloneStockSection, ['suppliers', 'settings'], true) ? $standaloneStockSection : null;
    $stockPageTitle = match ($standaloneStockSection) {
        'suppliers' => 'सप्लायर',
        'settings' => 'स्टॉक सेटिंग',
        default => 'स्टॉक प्रबंधन',
    };
@endphp

@section('title', $stockPageTitle)
@section('page-title', $stockPageTitle)

@section('content')
<div data-inventory-stock data-can-manage="{{ auth()->user()->can('create', App\Modules\Inventory\Domain\Models\Product::class) ? '1' : '0' }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · STOCK CONTROL</span>
            <h1>{{ $stockPageTitle }}</h1>
            @if ($standaloneStockSection === 'suppliers')
                <p>अपनी दुकान के सप्लायर की सूची और जानकारी प्रबंधित करें।</p>
            @elseif ($standaloneStockSection === 'settings')
                <p>स्टॉक चेतावनी और खरीद पर GST की डिफ़ॉल्ट सेटिंग तय करें।</p>
            @else
                <p>अपनी दुकान के माल को देखें, दर्ज करें और उसका हिसाब मिलाएँ।</p>
                <a href="{{ route('inventory.products') }}" class="btn btn-outline-secondary"><i class="ti ti-package me-1"></i> उत्पाद</a>
            @endif
        </div>
    </div>

    @unless ($standaloneStockSection)
    <nav class="inventory-stock-navigation mb-3" aria-label="स्टॉक प्रबंधन">
        <button class="btn btn-outline-primary inventory-stock-change" type="button" data-stock-change aria-expanded="false" aria-controls="stock-task-chooser">
            <i class="ti ti-switch-horizontal me-1" aria-hidden="true"></i> दूसरा काम चुनें
        </button>
        <div class="inventory-stock-chooser d-none" id="stock-task-chooser" data-stock-chooser>
        <div class="inventory-stock-groups" role="group" aria-label="काम चुनें">
            <button class="btn btn-primary" type="button" data-stock-group="status" aria-pressed="true">माल देखें</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-group="inward" aria-pressed="false">माल दर्ज करें</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-group="returns" aria-pressed="false">वापसी या खराब माल</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-group="correction" aria-pressed="false">स्टॉक मिलाएँ</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-group="other" aria-pressed="false">इतिहास, सप्लायर और सेटिंग</button>
        </div>
        <div class="inventory-stock-sections" role="group" aria-label="इस काम के विकल्प">
            <button class="btn btn-primary" type="button" data-stock-section="batches" data-stock-group-item="status" aria-pressed="true">उपलब्ध माल</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="alerts" data-stock-group-item="status" aria-pressed="false">कम या एक्सपायरी वाला माल</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="purchases" data-stock-group-item="inward" aria-pressed="false" hidden>खरीद का रिकॉर्ड</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="opening" data-stock-group-item="inward" aria-pressed="false" hidden>पहले से रखा माल</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="supplier-returns" data-stock-group-item="returns" aria-pressed="false" hidden>सप्लायर को माल लौटाएँ</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="write-offs" data-stock-group-item="returns" aria-pressed="false" hidden>खराब या एक्सपायरी माल</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="reconciliation" data-stock-group-item="correction" aria-pressed="false" hidden>माल की गिनती मिलाएँ</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="adjustments" data-stock-group-item="correction" aria-pressed="false" hidden>मात्रा में सुधार दर्ज करें</button>
            <button class="btn btn-outline-secondary" type="button" data-stock-section="movements" data-stock-group-item="other" aria-pressed="false" hidden>माल आने-जाने का पुराना हिसाब</button>
        </div>
        </div>
    </nav>
    @endunless

    @unless ($standaloneStockSection)
    <div class="inventory-stock-breadcrumb mb-3" data-stock-breadcrumb aria-live="polite">
        <span>स्टॉक प्रबंधन</span><i class="ti ti-chevron-right" aria-hidden="true"></i><strong>माल देखें</strong><i class="ti ti-chevron-right" aria-hidden="true"></i><strong>उपलब्ध माल</strong>
    </div>
    @endunless

    <div id="stock-feedback" class="mb-3" role="status" aria-live="polite"></div>
    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="alerts">
        <div class="content-card-header"><div><h2 class="h3 mb-1">चेतावनियाँ</h2><p class="text-secondary mb-0 small">कम स्टॉक और समाप्ति के करीब पहुँच रहे उत्पाद यहाँ देखें।</p></div></div>
        <div class="p-3" data-stock-alerts></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="purchases">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">खरीद रजिस्टर</h2><p class="text-secondary mb-0 small">खरीद को स्टॉक में दर्ज करने पर ही उपलब्ध मात्रा बढ़ेगी।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-stock-create="purchase"><i class="ti ti-plus me-1"></i> नई खरीद</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content><select class="form-select" style="max-width:180px" data-doc-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select></div>
        <div class="table-responsive" data-stock-documents></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="adjustments">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">स्टॉक में मात्रा सुधार</h2><p class="text-secondary mb-0 small">भौतिक स्टॉक मिलान के लिए मात्रा बढ़ाएँ या घटाएँ। हर बदलाव का कारण दर्ज होगा।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-adjustment-create><i class="ti ti-plus me-1"></i> मात्रा में सुधार दर्ज करें</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content>
            <select class="form-select" style="max-width:180px" data-adjustment-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select>
        </div>
        <div class="table-responsive" data-stock-adjustments></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="write-offs">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">खराब / समाप्त माल का रिकॉर्ड</h2><p class="text-secondary mb-0 small">खराब या समाप्त माल को चुने हुए बैच से अलग दर्ज करें। स्टॉक में दर्ज करने पर उपलब्ध मात्रा घटेगी।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-writeoff-create><i class="ti ti-plus me-1"></i> खराब / समाप्त माल दर्ज करें</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content>
            <select class="form-select" style="max-width:180px" data-writeoff-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select>
        </div>
        <div class="table-responsive" data-stock-write-offs></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="opening">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">शुरुआती स्टॉक का रिकॉर्ड</h2><p class="text-secondary mb-0 small">हर उत्पाद के बैच का शुरुआती स्टॉक केवल एक बार दर्ज करें।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-stock-create="opening"><i class="ti ti-plus me-1"></i> शुरुआती स्टॉक दर्ज करें</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content><select class="form-select" style="max-width:180px" data-doc-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select></div>
        <div class="table-responsive" data-stock-documents></div>
    </section>
    @endunless

    @if (!$standaloneStockSection || $standaloneStockSection === 'suppliers')
    <section class="content-card d-none" data-stock-panel="suppliers">
        <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h3 mb-0">सप्लायर</h2><p class="text-secondary mb-0 small">खरीद में वैकल्पिक सप्लायर का रिकॉर्ड रखें।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button type="button" class="btn btn-primary" data-supplier-add><i class="ti ti-plus me-1"></i> नया सप्लायर</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content><input class="form-control" style="max-width:320px" type="search" placeholder="सप्लायर खोजें" data-supplier-search><select class="form-select" style="max-width:180px" data-supplier-status><option value="active">सक्रिय</option><option value="inactive">निष्क्रिय</option><option value="all">सभी</option></select></div>
        <div class="table-responsive" data-stock-suppliers></div>
    </section>
    @endif

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="supplier-returns">
        <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h3 mb-0">सप्लायर वापसी रजिस्टर</h2><p class="text-secondary mb-0 small">पोस्ट की गई Purchase के मूल बैच से ही माल वापस करें।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button type="button" class="btn btn-primary" data-supplier-return-create><i class="ti ti-plus me-1"></i> नई सप्लायर वापसी</button>
            @endcan
        </div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content>
            <select class="form-select" style="max-width:180px" data-supplier-return-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select>
        </div>
        <div class="table-responsive" data-supplier-return-table></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card" data-stock-panel="batches">
        <div class="content-card-header"><div><h2 class="h3 mb-1">उपलब्ध स्टॉक</h2><p class="text-secondary mb-0 small">हर उत्पाद की कुल बची मात्रा और उसके अलग-अलग बैच देखें।</p></div></div>
        <div class="inventory-stock-filters p-3" data-stock-filter-content>
            <div>
                <label class="form-label" for="stock-batch-expiry">बैच की एक्सपायरी तारीख</label>
                <select class="form-select" id="stock-batch-expiry" data-batch-expiry>
                    <option value="active">अभी इस्तेमाल योग्य बैच</option>
                    <option value="expiring">अगले 30 दिनों में समाप्त होने वाले</option>
                    <option value="expired">समाप्त हो चुके बैच</option>
                    <option value="all">सभी बैच</option>
                </select>
                <div class="form-hint">यह फ़िल्टर बैच पर लिखी एक्सपायरी तारीख के अनुसार माल दिखाता है, माल खत्म होने के अनुसार नहीं।</div>
            </div>
            <div>
                <label class="form-label" for="stock-batch-availability">स्टॉक की स्थिति</label>
                <select class="form-select" id="stock-batch-availability" data-batch-availability>
                    <option value="available">जिनमें मात्रा बाकी है</option>
                    <option value="all">सभी बैच (खाली बैच सहित)</option>
                    <option value="all_products">सभी उत्पाद (बिना बैच वाले भी)</option>
                </select>
                <div class="form-hint">तीसरा विकल्प उन उत्पादों को भी दिखाएगा जिनका कोई बैच दर्ज नहीं है।</div>
            </div>
            <div class="inventory-stock-filter-action"></div>
        </div>
        <div class="p-3 pb-0" data-product-stock-summary></div>
        <div class="table-responsive" data-stock-batches></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="movements">
        <div class="content-card-header"><h2 class="h3 mb-0">अपरिवर्तनीय स्टॉक हिसाब</h2></div>
        <div class="p-3 d-flex flex-wrap gap-2" data-stock-filter-content><input class="form-control" type="date" data-movement-from style="max-width:180px"><input class="form-control" type="date" data-movement-to style="max-width:180px"></div>
        <div class="table-responsive" data-stock-movements></div>
    </section>
    @endunless

    @unless ($standaloneStockSection)
    <section class="content-card d-none" data-stock-panel="reconciliation">
        <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h3 mb-0">स्टॉक मिलान</h2><p class="small text-secondary mb-0">स्टॉक हिसाब और उपलब्ध मात्रा का मिलान करें।</p></div>
        </div>
        <div class="p-3" data-stock-filter-content><label class="form-check"><input class="form-check-input" type="checkbox" data-reconciliation-mismatches><span class="form-check-label">केवल अंतर दिखाएँ</span></label></div>
        <div class="p-3" data-stock-reconciliation></div>
    </section>
    @endunless

    @if (!$standaloneStockSection || $standaloneStockSection === 'settings')
    <section class="content-card d-none" data-stock-panel="settings">
        <div class="content-card-header"><div><h2 class="h3 mb-1">इन्वेंटरी सेटिंग</h2><p class="text-secondary mb-0 small">यहाँ तय करें कि आपकी दुकान में स्टॉक की चेतावनी और GST का डिफ़ॉल्ट व्यवहार क्या रहेगा।</p></div></div>
        <form class="inventory-settings-form p-3" data-stock-settings>
            <section class="inventory-setting-item">
                <div>
                    <h3 class="h4 mb-1">समाप्ति की चेतावनी</h3>
                    <p class="text-secondary mb-3">किसी बैच की समाप्ति से कितने दिन पहले आपको चेतावनी दिखानी है?</p>
                    <label class="form-label" for="stock-expiry-days">चेतावनी कितने दिन पहले दें?</label>
                    <div class="inventory-setting-number"><input class="form-control" id="stock-expiry-days" name="default_expiry_alert_days" type="number" min="1" max="3650" step="1" required><span>दिन पहले</span></div>
                    <div class="form-hint">शुरुआती सेटिंग 30 दिन है। किसी उत्पाद के लिए अलग अवधि तय की गई हो तो वही लागू होगी।</div>
                </div>
            </section>
            <section class="inventory-setting-item">
                <div>
                    <h3 class="h4 mb-1">खरीद पर GST का लाभ (ITC)</h3>
                    <p class="text-secondary mb-3">क्या आपकी दुकान खरीद के बिल पर दिए GST का Input Tax Credit ले सकती है?</p>
                    <label class="form-check inventory-setting-toggle" for="stock-itc-default">
                        <input class="form-check-input" id="stock-itc-default" name="default_itc_eligible" type="checkbox" value="1">
                        <span class="form-check-label">हाँ, मेरी दुकान को खरीद पर GST Input Tax Credit (ITC) मिलता है।</span>
                    </label>
                    <div class="form-hint">यह नई Purchase के लिए शुरुआती विकल्प होगा। जरूरत पड़ने पर हर Purchase में इसे अलग से बदला जा सकता है। पुरानी Purchase पर इसका असर नहीं होगा।</div>
                </div>
            </section>
            <div class="inventory-settings-actions"><button class="btn btn-primary" type="submit"><i class="ti ti-device-floppy me-1"></i> सेटिंग सेव करें</button></div>
        </form>
    </section>
    @endif
</div>
@endsection

@push('drawers')
<x-ui.action-drawer id="inventory-action-drawer" title="स्टॉक दस्तावेज़" width="wide">
    <div data-inventory-drawer-content></div>
    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-drawer-close>बंद करें</button>
        <button type="submit" form="inventory-stock-document-form" class="btn btn-primary" data-stock-save>अभी सेव करें</button>
    </x-slot:footer>
</x-ui.action-drawer>
@endpush
