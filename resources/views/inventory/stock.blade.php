@extends('layouts.app')

@section('title', 'स्टॉक प्रबंधन')
@section('page-title', 'स्टॉक प्रबंधन')

@section('content')
<div data-inventory-stock data-can-manage="{{ auth()->user()->can('create', App\Modules\Inventory\Domain\Models\Product::class) ? '1' : '0' }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · STOCK CONTROL</span>
            <h1>स्टॉक प्रबंधन</h1>
            <p>अपनी दुकान के माल को देखें, दर्ज करें और उसका हिसाब मिलाएँ।</p>
        </div>
    </div>

    <nav class="inventory-stock-navigation mb-3" aria-label="स्टॉक प्रबंधन">
        <div class="inventory-stock-chooser" id="stock-task-chooser" data-stock-chooser>
            <div class="inventory-stock-groups" data-stock-main-options role="group" aria-label="स्टॉक का काम चुनें">
                <button class="inventory-stock-task" type="button" data-stock-group="status">
                    <span class="inventory-stock-task-icon"><i class="ti ti-package" aria-hidden="true"></i></span>
                    <span class="inventory-stock-task-copy"><strong>माल देखें</strong><small>उपलब्ध, कम और एक्सपायरी वाला माल देखें</small></span>
                    <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                </button>
                <button class="inventory-stock-task" type="button" data-stock-group="inward">
                    <span class="inventory-stock-task-icon"><i class="ti ti-package-import" aria-hidden="true"></i></span>
                    <span class="inventory-stock-task-copy"><strong>माल दर्ज करें</strong><small>दुकान में आए या पहले से रखे माल की एंट्री करें</small></span>
                    <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                </button>
                <button class="inventory-stock-task" type="button" data-stock-group="returns">
                    <span class="inventory-stock-task-icon"><i class="ti ti-package-export" aria-hidden="true"></i></span>
                    <span class="inventory-stock-task-copy"><strong>वापसी या खराब माल</strong><small>सप्लायर वापसी और खराब माल दर्ज करें</small></span>
                    <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                </button>
                <button class="inventory-stock-task" type="button" data-stock-group="correction">
                    <span class="inventory-stock-task-icon"><i class="ti ti-clipboard-check" aria-hidden="true"></i></span>
                    <span class="inventory-stock-task-copy"><strong>स्टॉक मिलाएँ</strong><small>गिनती करें और मात्रा में अंतर सुधारें</small></span>
                    <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                </button>
                <button class="inventory-stock-task inventory-stock-task-secondary" type="button" data-stock-group="history">
                    <span class="inventory-stock-task-icon"><i class="ti ti-history" aria-hidden="true"></i></span>
                    <span class="inventory-stock-task-copy"><strong>माल आने-जाने का पुराना हिसाब</strong><small>स्टॉक के पुराने लेन-देन देखें</small></span>
                    <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                </button>
            </div>
            <div class="inventory-stock-submenu d-none" data-stock-submenu>
                <div class="inventory-stock-submenu-heading">
                    <button class="inventory-stock-back" type="button" data-stock-menu-back><i class="ti ti-arrow-left" aria-hidden="true"></i><span>सभी काम</span></button>
                    <div class="inventory-stock-submenu-title-wrap">
                        <span class="inventory-stock-submenu-eyebrow">स्टॉक प्रबंधन</span>
                        <h2 data-stock-submenu-title>माल दर्ज करें</h2>
                    </div>
                </div>
                <div class="inventory-stock-sections" role="group" aria-label="काम का विकल्प">
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="batches" data-stock-group-item="status">
                        <span class="inventory-stock-task-icon"><i class="ti ti-package" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>उपलब्ध माल</strong><small>उत्पादों और बैच में बची हुई मात्रा देखें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="alerts" data-stock-group-item="status">
                        <span class="inventory-stock-task-icon"><i class="ti ti-alert-triangle" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>कम या एक्सपायरी वाला माल</strong><small>कम मात्रा और समाप्ति के जोखिम वाले उत्पाद देखें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="purchases" data-stock-group-item="inward">
                        <span class="inventory-stock-task-icon"><i class="ti ti-shopping-bag" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>खरीद का रिकॉर्ड</strong><small>दुकान में खरीदा हुआ माल दर्ज करें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="opening" data-stock-group-item="inward">
                        <span class="inventory-stock-task-icon"><i class="ti ti-package-import" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>पहले से रखा माल</strong><small>पहले से दुकान में मौजूद माल की शुरुआती मात्रा दर्ज करें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="supplier-returns" data-stock-group-item="returns">
                        <span class="inventory-stock-task-icon"><i class="ti ti-package-export" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>सप्लायर को माल लौटाएँ</strong><small>खरीद के बैच से सप्लायर वापसी दर्ज करें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="write-offs" data-stock-group-item="returns">
                        <span class="inventory-stock-task-icon"><i class="ti ti-trash-x" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>खराब या एक्सपायरी माल</strong><small>खराब या समाप्त माल को स्टॉक से अलग दर्ज करें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="reconciliation" data-stock-group-item="correction">
                        <span class="inventory-stock-task-icon"><i class="ti ti-clipboard-check" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>माल की गिनती मिलाएँ</strong><small>हाथ से गिनी मात्रा का सिस्टम रिकॉर्ड से मिलान करें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="adjustments" data-stock-group-item="correction">
                        <span class="inventory-stock-task-icon"><i class="ti ti-adjustments" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>मात्रा में सुधार दर्ज करें</strong><small>कारण के साथ स्टॉक की मात्रा में बदलाव दर्ज करें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                    <button class="inventory-stock-task inventory-stock-subtask" type="button" data-stock-section="movements" data-stock-group-item="history" hidden>
                        <span class="inventory-stock-task-icon"><i class="ti ti-history" aria-hidden="true"></i></span>
                        <span class="inventory-stock-task-copy"><strong>माल आने-जाने का पुराना हिसाब</strong><small>स्टॉक की पुरानी आवक और जावक देखें</small></span>
                        <i class="ti ti-chevron-right inventory-stock-task-arrow" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>
    </nav>
    <div class="inventory-stock-return mb-3 d-none" data-stock-return>
        <button class="btn btn-outline-secondary" type="button" data-stock-return-home><i class="ti ti-arrow-left me-1" aria-hidden="true"></i> स्टॉक के मुख्य कामों पर वापस जाएँ</button>
        <div class="inventory-stock-breadcrumb mt-2" data-stock-breadcrumb aria-live="polite"></div>
    </div>

    <div id="stock-feedback" class="mb-3" role="status" aria-live="polite"></div>
    <section class="content-card d-none" data-stock-panel="alerts">
        <div class="content-card-header"><div><h2 class="h3 mb-1">स्टॉक पर ध्यान दें</h2><p class="text-secondary mb-0 small">कम मात्रा और समाप्ति के जोखिम वाले उत्पादों की समीक्षा करें।</p></div></div>
        <div class="p-3" data-stock-alerts></div>
    </section>

    <section class="content-card d-none" data-stock-panel="purchases">
        <div class="content-card-header inventory-stock-purchase-header">
            <div class="inventory-stock-purchase-heading"><h2 class="h3 mb-0">खरीद रजिस्टर</h2><p class="text-secondary mb-0 small">खरीद को स्टॉक में दर्ज करने पर ही उपलब्ध मात्रा बढ़ेगी।</p></div>
            <div class="inventory-stock-header-actions">
                @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                    <button class="btn btn-primary inventory-stock-purchase-create" type="button" data-stock-create="purchase"><i class="ti ti-plus me-1"></i> नई खरीद</button>
                @endcan
            </div>
        </div>
        <div class="inventory-stock-filterbar p-3 d-flex flex-wrap gap-2" data-stock-filter-content><select class="form-select" style="max-width:180px" data-doc-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select></div>
        <div class="table-responsive" data-stock-documents></div>
    </section>

    <section class="content-card d-none" data-stock-panel="adjustments">
        <div class="content-card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div><h2 class="h3 mb-0">स्टॉक में मात्रा सुधार</h2><p class="text-secondary mb-0 small">भौतिक स्टॉक मिलान के लिए मात्रा बढ़ाएँ या घटाएँ। हर बदलाव का कारण दर्ज होगा।</p></div>
            @can('create', App\Modules\Inventory\Domain\Models\Product::class)
                <button class="btn btn-primary" type="button" data-adjustment-create><i class="ti ti-plus me-1"></i> मात्रा में सुधार दर्ज करें</button>
            @endcan
        </div>
        <div class="inventory-stock-filterbar p-3 d-flex flex-wrap gap-2" data-stock-filter-content>
            <select class="form-select" style="max-width:180px" data-adjustment-status><option value="all">सभी स्थितियाँ</option><option value="draft">अधूरा</option><option value="posted">स्टॉक में दर्ज</option></select>
        </div>
        <div class="table-responsive" data-stock-adjustments></div>
    </section>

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

    <section class="content-card" data-stock-panel="batches">
        <div class="content-card-header"><div><h2 class="h3 mb-1">उपलब्ध स्टॉक</h2><p class="text-secondary mb-0 small">उत्पाद के अनुसार बची मात्रा देखें और ज़रूरत पर बैच का विवरण खोलें।</p></div></div>
        <div class="inventory-stock-filters inventory-stock-filterbar p-3" data-stock-filter-content>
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

    <section class="content-card d-none" data-stock-panel="movements">
        <div class="content-card-header"><div><h2 class="h3 mb-1">माल आने-जाने का पुराना हिसाब</h2><p class="text-secondary mb-0 small">स्टॉक में हुई हर आवक और जावक की तारीखवार जानकारी। पुराने रिकॉर्ड बदले नहीं जाते।</p></div></div>
        <div class="inventory-stock-filterbar inventory-stock-date-filters p-3 d-flex flex-wrap gap-2" data-stock-filter-content>
            <label><span>किस तारीख से</span><input class="form-control" type="date" data-movement-from aria-label="किस तारीख से"></label>
            <label><span>किस तारीख तक</span><input class="form-control" type="date" data-movement-to aria-label="किस तारीख तक"></label>
        </div>
        <div class="table-responsive" data-stock-movements></div>
    </section>

    <section class="content-card d-none" data-stock-panel="reconciliation">
        <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h2 class="h3 mb-0">स्टॉक मिलान</h2><p class="small text-secondary mb-0">स्टॉक हिसाब और उपलब्ध मात्रा का मिलान करें।</p></div>
        </div>
        <div class="inventory-stock-filterbar p-3" data-stock-filter-content><label class="form-check"><input class="form-check-input" type="checkbox" data-reconciliation-mismatches><span class="form-check-label">केवल अंतर दिखाएँ</span></label></div>
        <div class="p-3" data-stock-reconciliation></div>
    </section>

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
