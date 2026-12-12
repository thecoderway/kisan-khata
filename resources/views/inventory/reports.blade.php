@extends('layouts.app')

@section('title', 'इन्वेंटरी रिपोर्ट')
@section('page-title', 'इन्वेंटरी रिपोर्ट')

@section('content')
<div data-inventory-reports data-api-base="{{ url('/api/v1/inventory/reports') }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · READ ONLY REPORTS</span>
            <h1>इन्वेंटरी रिपोर्ट</h1>
            <p>स्टॉक, खरीद, वापसी और समायोजन का रिकॉर्ड देखें। यहाँ कोई रिकॉर्ड बदला या पोस्ट नहीं होता।</p>
        </div>
        <a href="{{ route('inventory.stock') }}" class="btn btn-outline-secondary"><i class="ti ti-box-seam me-1"></i> स्टॉक प्रबंधन</a>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="रिपोर्ट चुनें" data-report-tabs>
        <button type="button" class="btn btn-primary" data-report="product-stock">उत्पाद / स्टॉक</button>
        <button type="button" class="btn btn-outline-secondary" data-report="batches">बैच स्टॉक</button>
        <button type="button" class="btn btn-outline-secondary" data-report="low-stock">कम स्टॉक</button>
        <button type="button" class="btn btn-outline-secondary" data-report="expiry">एक्सपायरी</button>
        <button type="button" class="btn btn-outline-secondary" data-report="purchases">खरीद</button>
        <button type="button" class="btn btn-outline-secondary" data-report="stock-movements">स्टॉक हिसाब</button>
        <button type="button" class="btn btn-outline-secondary" data-report="customer-returns">ग्राहक वापसी</button>
        <button type="button" class="btn btn-outline-secondary" data-report="supplier-returns">सप्लायर वापसी</button>
        <button type="button" class="btn btn-outline-secondary" data-report="adjustments">एडजस्टमेंट</button>
        <button type="button" class="btn btn-outline-secondary" data-report="write-offs">डैमेज / एक्सपायरी</button>
    </div>

    <section class="content-card mb-3">
        <div class="content-card-header"><div><h2 class="h3 mb-1" data-report-title>उत्पाद / स्टॉक</h2><p class="text-secondary small mb-0" data-report-description>वर्तमान उपलब्ध स्टॉक और न्यूनतम स्टॉक की स्थिति।</p></div></div>
        <div class="p-3 d-flex flex-wrap gap-2 align-items-end">
            <label class="flex-grow-1" style="min-width:200px;max-width:320px"><span class="form-label">खोजें</span><input type="search" class="form-control" placeholder="नाम, कोड या दस्तावेज़" data-report-search></label>
            <label data-report-date-filter><span class="form-label">तारीख से</span><input type="date" class="form-control" data-report-from></label>
            <label data-report-date-filter><span class="form-label">तारीख तक</span><input type="date" class="form-control" data-report-to></label>
            <label><span class="form-label">स्थिति</span><select class="form-select" data-report-status><option value="all">सभी</option><option value="active">सक्रिय</option><option value="inactive">निष्क्रिय</option><option value="posted">Posted</option><option value="draft">Draft</option><option value="expired">Expired</option><option value="expiring_soon">जल्द समाप्त</option></select></label>
            <label><span class="form-label">प्रति पेज</span><select class="form-select" data-report-page-size><option>10</option><option selected>20</option><option>50</option><option>100</option></select></label>
            <button type="button" class="btn btn-primary" data-report-apply><i class="ti ti-filter me-1"></i> लागू करें</button>
            <button type="button" class="btn btn-outline-secondary" data-report-reset>रीसेट</button>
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
