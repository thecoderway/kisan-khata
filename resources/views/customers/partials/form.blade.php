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
                    <input id="name_original" name="name_original" value="{{ old('name_original', $customer?->name_original) }}" class="form-control" maxlength="255" autocomplete="name" placeholder="जैसे: रामलाल" required>
                </div>
                <input type="hidden" name="name_original_language" value="{{ old('name_original_language', $customer?->name_original_language ?? 'hi') }}">
                <div class="col-md-6">
                    <label for="mobile" class="form-label">मोबाइल नंबर</label>
                    <input id="mobile" name="mobile" value="{{ old('mobile', $customer?->mobile) }}" class="form-control" maxlength="20" inputmode="tel" autocomplete="tel" placeholder="मोबाइल नंबर लिखें">
                </div>
            </div>
        </section>

        <hr class="my-4">
        <section
            x-data="customerLocation"
            data-village-code="{{ old('village_code', $customer?->village_code ?? ($locationDefaults['village_code'] ?? '')) }}"
            data-endpoint="{{ route('customers.villages') }}"
        >
            <div class="form-section-heading"><i class="ti ti-map-pin"></i><div><h2>गाँव</h2><p>ग्राहक का गाँव खोजकर चुनें।</p></div></div>
            <div>
                <label for="customer-village-search" class="form-label">गाँव का नाम</label>
                <input id="customer-village-search" type="search" class="form-control" placeholder="गाँव खोजें" autocomplete="off"
                    role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                    aria-controls="customer-village-options" x-ref="villageInput" x-model="villageSearch"
                    @focus="openVillageMenuIfReady()" @keydown.escape.prevent="closeVillageMenu()"
                    @keydown.arrow-down.prevent="focusFirstVillageOption()"
                    @input.debounce.250ms="onVillageInput()">
                <input type="hidden" name="village_code" x-model="villageCode">
                <template x-teleport="body">
                    <div id="customer-village-options" class="list-group customer-village-options"
                        role="listbox" x-ref="villageMenu" aria-label="गाँव के विकल्प" hidden>
                        <template x-for="item in villages" :key="item.code">
                            <button type="button" class="list-group-item list-group-item-action customer-village-option"
                                role="option" :aria-label="item.label" @click="selectVillage(item)" x-text="item.label"></button>
                        </template>
                    </div>
                </template>
            </div>
            <p class="text-danger small mt-2" role="alert" x-show="error" x-text="error"></p>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" @click="clearLocation()">चुना हुआ गाँव हटाएँ</button>
        </section>


    </form>
