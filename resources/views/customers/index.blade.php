@extends('layouts.app')

@section('title', 'ग्राहक')
@section('page-title', 'ग्राहक')

@section('content')
    <div class="page-heading customer-page-heading">
        <div>
            <span class="eyebrow">ग्राहक प्रबंधन</span>
            <h1>ग्राहक</h1>
            <p>अपनी दुकान के ग्राहकों को आसानी से खोजें और उनकी जानकारी देखें।</p>
        </div>
        @can('create', App\Models\Customer::class)
            <button type="button" class="btn btn-primary kk-primary customer-add-button" data-customer-drawer data-url="{{ route('customers.create', ['drawer' => 1]) }}" data-title="नया ग्राहक" data-width="wide">
                <i class="ti ti-user-plus me-1" aria-hidden="true"></i> नया ग्राहक जोड़ें
            </button>
        @endcan
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any() && ! $drawerContent)
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <section class="content-card customer-directory">
        <form method="GET" action="{{ route('customers.index') }}" class="customer-filters" data-customer-filters data-village-options-url="{{ route('customers.villages') }}">
            <div class="customer-search-row">
                <label for="customer-search" class="visually-hidden">ग्राहक का नाम या मोबाइल नंबर खोजें</label>
                <div class="customer-search-box">
                    <i class="ti ti-search" aria-hidden="true"></i>
                    <input id="customer-search" name="q" value="{{ $search }}" class="form-control" placeholder="ग्राहक का नाम या मोबाइल नंबर लिखें" maxlength="100" autocomplete="off">
                </div>
                <a href="{{ route('customers.index') }}" class="btn btn-outline-secondary customer-filter-reset" data-customer-filter-reset @if ($search === '' && $status === 'active' && $villageCode === '') hidden @endif>साफ़ करें</a>
            </div>

            <details class="customer-filter-details" @if ($status !== 'active' || $villageCode !== '') open @endif>
                <summary>
                    <span><i class="ti ti-adjustments-horizontal me-1" aria-hidden="true"></i> गाँव और अन्य फ़िल्टर</span>
                    <i class="ti ti-chevron-down customer-filter-chevron" aria-hidden="true"></i>
                </summary>
                <div class="customer-filter-options">
                    <div class="customer-filter-field position-relative" data-village-filter>
                        <label for="customer-village-search" class="form-label">गाँव</label>
                        <input id="customer-village-search" type="search" class="form-control" placeholder="गाँव का नाम लिखें" autocomplete="off"
                            role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false"
                            aria-controls="customer-village-options" data-village-search
                            value="{{ $selectedVillage ? collect([$selectedVillage->villageNameLocal ?: $selectedVillage->villageNameEnglish, $selectedVillage->subdistrictNameLocal ?: $selectedVillage->subdistrictNameEnglish, $selectedVillage->districtNameLocal ?: $selectedVillage->districtNameEnglish])->filter()->implode(', ') : '' }}">
                        <input type="hidden" name="village_code" value="{{ $villageCode }}">
                        <div id="customer-village-options" class="list-group position-absolute start-0 top-100 mt-1 w-100 shadow"
                            style="z-index:1050;max-height:18rem;overflow-y:auto;" role="listbox" data-village-options hidden></div>
                        <small class="form-hint">गाँव खोजने के लिए कम से कम 2 अक्षर लिखें।</small>
                    </div>
                    <div class="customer-filter-field">
                        <label for="customer-status" class="form-label">किस तरह के ग्राहक दिखाएँ?</label>
                        <select id="customer-status" name="status" class="form-select">
                            <option value="active" @selected($status === 'active')>सक्रिय ग्राहक</option>
                            <option value="inactive" @selected($status === 'inactive')>निष्क्रिय ग्राहक</option>
                            @can('viewDeleted', App\Models\Customer::class)
                                <option value="deleted" @selected($status === 'deleted')>हटाए गए ग्राहक</option>
                            @endcan
                        </select>
                    </div>
                </div>
            </details>
        </form>

        <div class="visually-hidden" data-customer-filter-status role="status" aria-live="polite"></div>
        <div id="customer-results" data-customer-results>
            @include('customers.partials.results', ['customers' => $customers, 'search' => $search, 'status' => $status])
        </div>
    </section>
@endsection

@push('drawers')
    <x-ui.action-drawer id="customer-action-drawer" title="{{ match($drawerAction) { 'edit' => 'ग्राहक संपादित करें', 'deactivate' => 'ग्राहक निष्क्रिय करें', 'reactivate' => 'ग्राहक पुनः सक्रिय करें', 'soft-delete' => 'ग्राहक हटाएँ', 'restore' => 'ग्राहक वापस लाएँ', default => 'नया ग्राहक' } }}" width="wide">
        @if ($drawerContent)
            {!! $drawerContent !!}
        @endif
        <x-slot:footer>
            <button type="button" class="btn btn-outline-secondary" data-drawer-close>बंद करें</button>
            <button type="submit" form="customer-form" class="btn btn-primary kk-primary">{{ match($drawerAction) { 'deactivate' => 'निष्क्रिय करें', 'reactivate' => 'फिर से चालू करें', 'soft-delete' => 'ग्राहक हटाएँ', 'restore' => 'ग्राहक वापस लाएँ', default => 'सेव करें' } }} <i class="ti ti-check ms-1" aria-hidden="true"></i></button>
        </x-slot:footer>
    </x-ui.action-drawer>
@endpush
