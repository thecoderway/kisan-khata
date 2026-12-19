@extends('layouts.app')

@section('title', 'इन्वेंटरी रिपोर्ट')
@section('page-title', 'इन्वेंटरी रिपोर्ट')

@section('content')
<div data-inventory-reports data-api-base="{{ url('/api/v1/inventory/reports') }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · READ ONLY REPORTS</span>
            <h1>माल का हिसाब</h1>
            <p>दुकान के माल की स्थिति, आवक-जावक और वापसी का हिसाब देखें। यहाँ कोई रिकॉर्ड बदला या स्टॉक में दर्ज नहीं होता।</p>
        </div>
        <a href="{{ route('inventory.stock') }}" class="btn btn-outline-secondary"><i class="ti ti-box-seam me-1"></i> स्टॉक प्रबंधन</a>
    </div>

    <nav class="inventory-report-navigation mb-3" aria-label="इन्वेंटरी रिपोर्ट">
        <div class="inventory-report-groups" role="group" aria-label="आप कौन-सा हिसाब देखना चाहते हैं?">
            <button type="button" class="btn btn-primary" data-report-group="stock" aria-pressed="true">दुकान में कितना माल है?</button>
            <button type="button" class="btn btn-outline-secondary" data-report-group="attention" aria-pressed="false">किस माल पर ध्यान देना है?</button>
            <button type="button" class="btn btn-outline-secondary" data-report-group="transactions" aria-pressed="false">माल कब आया और कब निकला?</button>
            <button type="button" class="btn btn-outline-secondary" data-report-group="returns" aria-pressed="false">कितना माल वापस या खराब हुआ?</button>
        </div>
        <div class="inventory-report-options" role="group" aria-label="चुने हुए हिसाब के विकल्प">
            <button type="button" class="btn btn-primary" data-report="product-stock" data-report-group-item="stock" aria-pressed="true">उत्पाद और स्टॉक</button>
            <button type="button" class="btn btn-outline-secondary" data-report="batches" data-report-group-item="stock" aria-pressed="false">बैच का स्टॉक</button>
            <button type="button" class="btn btn-outline-secondary" data-report="low-stock" data-report-group-item="attention" aria-pressed="false" hidden>कम स्टॉक</button>
            <button type="button" class="btn btn-outline-secondary" data-report="expiry" data-report-group-item="attention" aria-pressed="false" hidden>एक्सपायरी वाला माल</button>
            <button type="button" class="btn btn-outline-secondary" data-report="purchases" data-report-group-item="transactions" aria-pressed="false" hidden>खरीद का रिकॉर्ड</button>
            <button type="button" class="btn btn-outline-secondary" data-report="stock-movements" data-report-group-item="transactions" aria-pressed="false" hidden>आवक-जावक का हिसाब</button>
            <button type="button" class="btn btn-outline-secondary" data-report="customer-returns" data-report-group-item="returns" aria-pressed="false" hidden>ग्राहक से वापसी</button>
            <button type="button" class="btn btn-outline-secondary" data-report="supplier-returns" data-report-group-item="returns" aria-pressed="false" hidden>सप्लायर को वापसी</button>
            <button type="button" class="btn btn-outline-secondary" data-report="adjustments" data-report-group-item="returns" aria-pressed="false" hidden>स्टॉक मात्रा सुधार</button>
            <button type="button" class="btn btn-outline-secondary" data-report="write-offs" data-report-group-item="returns" aria-pressed="false" hidden>खराब / समाप्त माल</button>
        </div>
    </nav>

    <section class="content-card mb-3">
        <div class="content-card-header"><div><h2 class="h3 mb-1" data-report-title>उत्पाद / स्टॉक</h2><p class="text-secondary small mb-0" data-report-description>वर्तमान उपलब्ध स्टॉक और न्यूनतम स्टॉक की स्थिति।</p></div></div>
        <div class="p-3 d-flex flex-wrap gap-2 align-items-end">
            <label class="flex-grow-1" style="min-width:200px;max-width:360px"><span class="form-label">रिपोर्ट में खोजें</span><input type="search" class="form-control" placeholder="नाम, कोड या दस्तावेज़" data-report-search></label>
            <button type="button" class="btn btn-primary" data-report-apply><i class="ti ti-filter me-1"></i> लागू करें</button>
            <button type="button" class="btn btn-outline-secondary" data-report-reset>रीसेट</button>
            <details class="w-100">
                <summary class="btn btn-outline-secondary">और फ़िल्टर</summary>
                <div class="d-flex flex-wrap gap-2 align-items-end pt-3">
                    <label data-report-date-filter><span class="form-label">तारीख से</span><input type="date" class="form-control" data-report-from></label>
                    <label data-report-date-filter><span class="form-label">तारीख तक</span><input type="date" class="form-control" data-report-to></label>
                    <label><span class="form-label">स्थिति</span><select class="form-select" data-report-status><option value="all">सभी</option><option value="active">सक्रिय</option><option value="inactive">निष्क्रिय</option><option value="posted">स्टॉक में दर्ज</option><option value="draft">अधूरा</option><option value="expired">समाप्त</option><option value="expiring_soon">जल्द समाप्त</option></select></label>
                    <label><span class="form-label">एक पेज पर रिकॉर्ड</span><select class="form-select" data-report-page-size><option>10</option><option selected>20</option><option>50</option><option>100</option></select></label>
                </div>
            </details>
        </div>
    </section>

    <div id="inventory-report-feedback" class="mb-3" role="status" aria-live="polite"></div>
    <div class="row g-3 mb-3" data-report-summary></div>
    <section class="content-card">
        <div class="table-responsive" data-report-table><div class="p-4 text-secondary">रिपोर्ट लोड हो रही है…</div></div>
        <div class="content-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 p-3" data-report-pagination></div>
    </section>
</div>
@endsection
