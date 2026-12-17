@if ($customers->isEmpty())
    <div class="empty-state customer-empty-state">
        <i class="ti ti-users" aria-hidden="true"></i>
        <h3>{{ $search !== '' ? 'इस नाम या नंबर का ग्राहक नहीं मिला' : 'यहाँ अभी कोई ग्राहक नहीं है' }}</h3>
        <p>{{ $search !== '' ? 'नाम या मोबाइल नंबर जाँचें, या खोज मिटाकर फिर कोशिश करें।' : 'ग्राहक जोड़ने के लिए नीचे दिए बटन को दबाएँ।' }}</p>
        @if ($status === 'active')
            @can('create', App\Models\Customer::class)
                <button type="button" class="btn btn-primary kk-primary" data-customer-drawer data-url="{{ route('customers.create', ['drawer' => 1]) }}" data-title="नया ग्राहक" data-width="wide">
                    <i class="ti ti-user-plus me-1" aria-hidden="true"></i> नया ग्राहक जोड़ें
                </button>
            @endcan
        @endif
    </div>
@else
    <div class="customer-mobile-list" aria-label="ग्राहकों की सूची">
        @foreach ($customers as $customer)
            <article class="customer-mobile-card">
                <div class="customer-mobile-card-main">
                    <div class="customer-mobile-card-heading">
                        <h2>{{ $customer->name_hi ?: $customer->name_original }}</h2>
                        @if ($customer->trashed())
                            <span class="badge bg-secondary-lt">हटाया गया</span>
                        @elseif ($customer->status === 'inactive')
                            <span class="badge bg-warning-lt">निष्क्रिय</span>
                        @else
                            <span class="badge bg-success-lt">सक्रिय</span>
                        @endif
                    </div>
                    @if ($customer->mobile)
                        <a class="customer-mobile-detail" href="tel:{{ preg_replace('/[^0-9+]/', '', $customer->mobile) }}">
                            <i class="ti ti-phone" aria-hidden="true"></i>{{ $customer->mobile }}
                        </a>
                    @else
                        <span class="customer-mobile-detail text-secondary"><i class="ti ti-phone-off" aria-hidden="true"></i>मोबाइल नंबर नहीं दिया</span>
                    @endif
                    <div class="customer-mobile-detail">
                        <i class="ti ti-map-pin" aria-hidden="true"></i>{{ $customer->village_name_local ?: $customer->village_name_english ?: 'गाँव नहीं चुना' }}
                    </div>
                </div>
                <div class="customer-mobile-card-actions">
                    @if (! $customer->trashed())
                        <a href="{{ route('customers.show', $customer) }}" class="btn btn-primary kk-primary customer-view-button">विवरण देखें</a>
                    @endif
                    <div class="dropdown customer-row-dropdown" data-customer-dropdown-portal>
                        <button class="btn btn-outline-secondary customer-more-button" type="button" data-bs-toggle="dropdown" data-bs-display="static" data-bs-boundary="viewport" aria-expanded="false" aria-label="{{ $customer->name_hi ?: $customer->name_original }} के अन्य विकल्प">
                            <i class="ti ti-dots-vertical" aria-hidden="true"></i>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            @if (! $customer->trashed())
                                <a class="dropdown-item" href="{{ route('customers.show', $customer) }}">विवरण देखें</a>
                            @endif
                            @can('update', $customer)
                                @if (! $customer->trashed())
                                    <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.edit', [$customer, 'drawer' => 1]) }}" data-title="ग्राहक संपादित करें" data-width="wide">संपादित करें</button>
                                @endif
                            @endcan
                            @if ($customer->trashed())
                                @can('restore', $customer)
                                    <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'restore', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक वापस लाएँ">ग्राहक वापस लाएँ</button>
                                @endcan
                            @else
                                @if ($customer->status === 'active')
                                    @can('deactivate', $customer)
                                        <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'deactivate', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक निष्क्रिय करें">निष्क्रिय करें</button>
                                    @endcan
                                @else
                                    @can('reactivate', $customer)
                                        <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'reactivate', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक पुनः सक्रिय करें">पुनः सक्रिय करें</button>
                                    @endcan
                                @endif
                                @can('softDelete', $customer)
                                    <button type="button" class="dropdown-item text-danger" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'soft-delete', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक हटाएँ">हटाएँ</button>
                                @endcan
                            @endif
                        </div>
                    </div>
                </div>
            </article>
        @endforeach
    </div>

    <div class="table-responsive customer-table-wrap customer-desktop-table">
        <table class="table table-vcenter user-table customer-directory-table">
            <thead><tr><th scope="col">ग्राहक</th><th scope="col">मोबाइल</th><th scope="col">गाँव</th><th scope="col">स्थिति</th><th scope="col" class="actions-column">कार्रवाई</th></tr></thead>
            <tbody>
                @foreach ($customers as $customer)
                    <tr>
                        <td>
                            @if (! $customer->trashed())
                                <a href="{{ route('customers.show', $customer) }}" class="fw-semibold text-reset text-decoration-none">{{ $customer->name_hi ?: $customer->name_original }}</a>
                            @else
                                <strong>{{ $customer->name_hi ?: $customer->name_original }}</strong>
                            @endif
                        </td>
                        <td>{{ $customer->mobile ?: '—' }}</td>
                        <td>{{ $customer->village_name_local ?: $customer->village_name_english ?: '—' }}</td>
                        <td>
                            @if ($customer->trashed())
                                <span class="badge bg-secondary-lt">हटाया गया</span>
                            @elseif ($customer->status === 'inactive')
                                <span class="badge bg-warning-lt">निष्क्रिय</span>
                            @else
                                <span class="badge bg-success-lt">सक्रिय</span>
                            @endif
                        </td>
                        <td>
                            <div class="dropdown customer-row-dropdown" data-customer-dropdown-portal>
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-display="static" data-bs-boundary="viewport" aria-expanded="false">कार्रवाई</button>
                                <div class="dropdown-menu dropdown-menu-end">
                                    @if (! $customer->trashed())
                                        <a class="dropdown-item" href="{{ route('customers.show', $customer) }}">विवरण देखें</a>
                                    @endif
                                    @can('update', $customer)
                                        @if (! $customer->trashed())
                                            <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.edit', [$customer, 'drawer' => 1]) }}" data-title="ग्राहक संपादित करें" data-width="wide">संपादित करें</button>
                                        @endif
                                    @endcan
                                    @if ($customer->trashed())
                                        @can('restore', $customer)
                                            <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'restore', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक वापस लाएँ">ग्राहक वापस लाएँ</button>
                                        @endcan
                                    @else
                                        @if ($customer->status === 'active')
                                            @can('deactivate', $customer)
                                                <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'deactivate', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक निष्क्रिय करें">निष्क्रिय करें</button>
                                            @endcan
                                        @else
                                            @can('reactivate', $customer)
                                                <button type="button" class="dropdown-item" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'reactivate', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक पुनः सक्रिय करें">पुनः सक्रिय करें</button>
                                            @endcan
                                        @endif
                                        @can('softDelete', $customer)
                                            <button type="button" class="dropdown-item text-danger" data-customer-drawer data-url="{{ route('customers.index', ['drawer_action' => 'soft-delete', 'drawer_customer_id' => $customer->id]) }}" data-title="ग्राहक हटाएँ">हटाएँ</button>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="customer-pagination-wrap">
    <div class="customer-pagination-summary text-secondary small" aria-live="polite">
        @if ($customers->total() > 0)
            कुल {{ $customers->total() }} में से <strong>{{ $customers->firstItem() }}–{{ $customers->lastItem() }}</strong> ग्राहक
        @else
            कुल 0 में से <strong>0–0</strong> ग्राहक
        @endif
    </div>
    <div class="customer-pagination-controls">
        <label class="customer-page-size d-flex align-items-center gap-2 small text-secondary">
            <span>एक बार में</span>
            <select class="form-select form-select-sm" data-customer-page-size aria-label="एक बार में कितने ग्राहक दिखाएँ">
                @foreach ([10, 20, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($customers->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
        {{ $customers->onEachSide(1)->links('pagination::bootstrap-5') }}
    </div>
</div>
