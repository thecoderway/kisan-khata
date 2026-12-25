@extends('layouts.app')

@section('title', 'स्टॉक सेटिंग')
@section('page-title', 'स्टॉक सेटिंग')

@section('content')
<div class="inventory-stock-settings-page" data-inventory-stock-settings>
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · SETTINGS</span>
            <h1>स्टॉक सेटिंग</h1>
            <p>स्टॉक चेतावनी और खरीद पर GST की डिफ़ॉल्ट सेटिंग तय करें।</p>
        </div>
    </div>

    <section class="content-card">
        <div class="content-card-header"><div><h2 class="h3 mb-1">इन्वेंटरी सेटिंग</h2><p class="text-secondary mb-0 small">ये सेटिंग आपकी दुकान के स्टॉक और नई खरीद पर लागू होंगी।</p></div></div>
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
</div>
@endsection
