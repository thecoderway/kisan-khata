@extends('layouts.app')

@section('title', 'उत्पाद')
@section('page-title', 'उत्पाद')

@section('content')
<div data-inventory-workspace="products">
<div class="page-heading">
    <div>
        <span class="eyebrow">INVENTORY · PRODUCT MASTER</span>
        <h1>उत्पाद</h1>
        <p>अपनी दुकान के उत्पाद, बिक्री मूल्य, इकाई और बारकोड प्रबंधित करें।</p>
    </div>
    @can('create', App\Modules\Inventory\Domain\Models\Product::class)
        <button type="button" class="btn btn-primary kk-primary" data-inventory-add-product>
            <i class="ti ti-plus me-1"></i> नया उत्पाद
        </button>
    @endcan
</div>

<div id="inventory-feedback" class="mb-3" role="status" aria-live="polite"></div>
<section class="content-card">
    <div class="content-card-header inventory-list-toolbar">
        <label class="inventory-search-field">
            <span class="form-label">उत्पाद खोजें</span>
            <input type="search" class="form-control" placeholder="नाम, कोड या बारकोड लिखें" data-inventory-search>
        </label>
        <label class="inventory-status-field">
            <span class="form-label">कौन-से उत्पाद दिखाएँ?</span>
            <select class="form-select" data-inventory-status>
                <option value="active">सक्रिय उत्पाद</option>
                @can('manageInventoryCategories')
                    <option value="inactive">निष्क्रिय उत्पाद</option>
                    <option value="all">सभी उत्पाद</option>
                @endcan
            </select>
        </label>
        <button type="button" class="btn btn-outline-secondary inventory-refresh-button" data-inventory-refresh aria-label="उत्पाद सूची ताज़ा करें"><i class="ti ti-refresh me-1"></i><span>ताज़ा करें</span></button>
    </div>
    <div class="table-responsive" data-inventory-products data-can-manage="{{ auth()->user()->can('create', App\Modules\Inventory\Domain\Models\Product::class) ? '1' : '0' }}">
        <div class="p-4 text-secondary">उत्पाद लोड हो रहे हैं…</div>
    </div>
</section>

</div>
@endsection

@push('drawers')
<x-ui.action-drawer id="inventory-action-drawer" title="उत्पाद" width="wide">
    <div data-inventory-drawer-content></div>
    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-drawer-close>बंद करें</button>
        <button type="submit" form="inventory-entity-form" class="btn btn-primary kk-primary" data-inventory-save>सेव करें <i class="ti ti-check ms-1"></i></button>
    </x-slot:footer>
</x-ui.action-drawer>
@endpush
