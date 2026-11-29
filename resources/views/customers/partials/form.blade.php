@if ($errors->any())
    <div class="alert alert-danger" role="alert" tabindex="-1" data-drawer-error-summary>
        <strong>जानकारी सेव नहीं हो सकी।</strong>
        <ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $customer ? route('customers.update', $customer) : route('customers.store') }}" id="customer-form" class="customer-drawer-form" data-drawer-ajax>
        @csrf
        @if ($drawerMode ?? false)
            <input type="hidden" name="drawer_context" value="1">
        @endif
        @if ($customer) @method('PUT') @endif

        <section>
            <div class="form-section-heading"><i class="ti ti-user"></i><div><h2>मुख्य जानकारी</h2><p>ग्राहक का नाम और संपर्क विवरण।</p></div></div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name_original" class="form-label">ग्राहक का नाम <span class="text-danger">*</span></label>
                    <input id="name_original" name="name_original" value="{{ old('name_original', $customer?->name_original) }}" class="form-control" maxlength="255" required>
                </div>
                <div class="col-md-6">
                    <label for="name_original_language" class="form-label">नाम किस भाषा में लिखा है? <span class="text-danger">*</span></label>
                    <select id="name_original_language" name="name_original_language" class="form-select" required>
                        <option value="hi" @selected(old('name_original_language', $customer?->name_original_language ?? 'hi') === 'hi')>हिंदी</option>
                        <option value="en" @selected(old('name_original_language', $customer?->name_original_language) === 'en')>अंग्रेज़ी</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="mobile" class="form-label">मोबाइल नंबर</label>
                    <input id="mobile" name="mobile" value="{{ old('mobile', $customer?->mobile) }}" class="form-control" maxlength="20" inputmode="tel">
                </div>
                <div class="col-md-6">
                    <label for="customer_code" class="form-label">ग्राहक कोड</label>
                    <input id="customer_code" value="{{ $customer?->customer_code ?: 'स्वचालित रूप से निर्धारित नहीं' }}" class="form-control" disabled>
                    <div class="form-hint">ग्राहक कोड का format अभी निर्धारित नहीं है।</div>
                </div>
            </div>
        </section>

        <hr class="my-4">
        <section>
            <div class="form-section-heading"><i class="ti ti-language"></i><div><h2>अनुवाद</h2><p>मूल नाम सुरक्षित रहता है। हिंदी और अंग्रेज़ी रूप अलग से संपादित कर सकते हैं।</p></div></div>
            <div class="row g-3">
                <div class="col-md-6"><label for="name_hi" class="form-label">हिंदी नाम</label><input id="name_hi" name="name_hi" value="{{ old('name_hi', $customer?->name_hi) }}" class="form-control" maxlength="255"></div>
                <div class="col-md-6"><label for="name_en" class="form-label">अंग्रेज़ी नाम</label><input id="name_en" name="name_en" value="{{ old('name_en', $customer?->name_en) }}" class="form-control" maxlength="255"></div>
            </div>
            <div class="form-hint mt-2">अनुवाद अपने-आप नहीं बनाया जाता। मूल नाम को बदलने के लिए ऊपर का मूल नाम field संपादित करें।</div>
        </section>

        <hr class="my-4">
        <section
            x-data="customerLocation(@js(['village_code' => old('village_code', $customer?->village_code ?? ($locationDefaults['village_code'] ?? null))]), @js(route('customers.villages')))"
        >
            <div class="form-section-heading"><i class="ti ti-map-pin"></i><div><h2>गाँव</h2><p>ग्राहक का गाँव खोजकर चुनें।</p></div></div>
            <div class="position-relative">
                <label for="customer-village-search" class="form-label">गाँव का नाम</label>
                <input id="customer-village-search" type="search" class="form-control" placeholder="गाँव खोजें…" autocomplete="off"
                    role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                    aria-controls="customer-village-options" x-model="villageSearch"
                    @input.debounce.250ms="villageCode = ''; searchVillages()">
                <input type="hidden" name="village_code" x-model="villageCode">
                <div id="customer-village-options" class="list-group position-absolute start-0 top-100 mt-1 w-100 shadow"
                    style="z-index: 1050; max-height: 18rem; overflow-y: auto;" role="listbox" x-show="villages.length > 0" x-cloak>
                    <template x-for="item in villages" :key="item.code">
                        <button type="button" class="list-group-item list-group-item-action" role="option"
                            @click="selectVillage(item)" x-text="item.label"></button>
                    </template>
                </div>
            </div>
            <p class="text-danger small mt-2" role="alert" x-show="error" x-text="error"></p>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" @click="clearLocation()">गाँव साफ़ करें</button>
        </section>

        <hr class="my-4">
        <section>
            <div class="form-section-heading"><i class="ti ti-notes"></i><div><h2>पता और नोट्स</h2><p>मूल पता सुरक्षित रखें; अनुवाद अलग fields में दर्ज करें।</p></div></div>
            <div class="row g-3">
                <div class="col-12"><label for="address_original" class="form-label">मूल पता</label><textarea id="address_original" name="address_original" class="form-control" rows="2" maxlength="2000">{{ old('address_original', $customer?->address_original) }}</textarea></div>
                <div class="col-md-6"><label for="address_original_language" class="form-label">पते की मूल भाषा</label><select id="address_original_language" name="address_original_language" class="form-select"><option value="">चुनें</option><option value="hi" @selected(old('address_original_language', $customer?->address_original_language) === 'hi')>हिंदी</option><option value="en" @selected(old('address_original_language', $customer?->address_original_language) === 'en')>English</option></select></div>
                <div class="col-md-6"><label for="notes" class="form-label">नोट्स</label><textarea id="notes" name="notes" class="form-control" rows="2" maxlength="5000">{{ old('notes', $customer?->notes) }}</textarea></div>
                <div class="col-md-6"><label for="address_hi" class="form-label">हिंदी पता</label><textarea id="address_hi" name="address_hi" class="form-control" rows="2" maxlength="2000">{{ old('address_hi', $customer?->address_hi) }}</textarea></div>
                <div class="col-md-6"><label for="address_en" class="form-label">अंग्रेज़ी पता</label><textarea id="address_en" name="address_en" class="form-control" rows="2" maxlength="2000">{{ old('address_en', $customer?->address_en) }}</textarea></div>
            </div>
        </section>

    </form>
