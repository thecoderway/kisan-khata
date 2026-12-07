@extends('layouts.app')

@section('title', 'उत्पाद')
@section('page-title', 'उत्पाद')

@section('content')
<div data-inventory-workspace="products">\n<div class="page-heading">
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
    <div class="content-card-header d-flex flex-wrap gap-2 align-items-center">
        <input type="search" class="form-control flex-grow-1" style="max-width:360px" placeholder="उत्पाद, कोड या बारकोड खोजें" data-inventory-search>
        <select class="form-select" style="max-width:180px" data-inventory-status>
            <option value="active">सक्रिय उत्पाद</option>
            @can('manageInventoryCategories')
                <option value="inactive">निष्क्रिय उत्पाद</option>
                <option value="all">सभी उत्पाद</option>
            @endcan
        </select>
        <button type="button" class="btn btn-outline-secondary" data-inventory-refresh><i class="ti ti-refresh"></i></button>
    </div>
    <div class="table-responsive" data-inventory-products data-can-manage="{{ auth()->user()->can('create', App\Modules\Inventory\Domain\Models\Product::class) ? '1' : '0' }}">
        <div class="p-4 text-secondary">उत्पाद लोड हो रहे हैं…</div>
    </div>
</section>

@can('manageInventoryCategories')
<section class="content-card mt-4">
    <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center">
        <div><h2 class="h3 mb-1">श्रेणियाँ</h2><p class="text-secondary mb-0">उत्पादों को व्यवस्थित करने के लिए श्रेणियाँ बनाएँ।</p></div>
        <button type="button" class="btn btn-outline-primary" data-inventory-add-category>नई श्रेणी</button>
    </div>
    <div class="table-responsive" data-inventory-categories><div class="p-3 text-secondary">लोड हो रहा है…</div></div>
</section>
<section class="content-card mt-4">
    <div class="content-card-header d-flex flex-wrap justify-content-between align-items-center">
        <div><h2 class="h3 mb-1">इकाइयाँ</h2><p class="text-secondary mb-0">इकाइयों को अपनी दुकान के अनुसार चालू या बंद करें।</p></div>
        <button type="button" class="btn btn-outline-primary" data-inventory-add-unit>नई इकाई</button>
    </div>
    <div class="table-responsive" data-inventory-units><div class="p-3 text-secondary">लोड हो रहा है…</div></div>
</section>
@endcan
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
