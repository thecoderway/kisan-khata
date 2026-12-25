@extends('layouts.app')

@section('title', 'सप्लायर')
@section('page-title', 'सप्लायर')

@section('content')
<div class="supplier-page" data-inventory-suppliers data-can-manage="{{ auth()->user()->can('create', App\Modules\Inventory\Domain\Models\Product::class) ? '1' : '0' }}">
    <div class="page-heading supplier-page-heading">
        <div>
            <span class="eyebrow">INVENTORY · SUPPLIERS</span>
            <h1>सप्लायर</h1>
            <p>अपनी दुकान के सप्लायर की सूची और जानकारी प्रबंधित करें।</p>
        </div>
        @can('create', App\Modules\Inventory\Domain\Models\Product::class)
            <button type="button" class="btn btn-primary supplier-add-button" data-supplier-add>
                <i class="ti ti-plus me-1" aria-hidden="true"></i> नया सप्लायर जोड़ें
            </button>
        @endcan
    </div>

    <section class="content-card supplier-list-card">
        <div class="content-card-header supplier-list-header">
            <div>
                <h2 class="h3 mb-1">सप्लायर सूची</h2>
                <p class="text-secondary mb-0 small">नाम से खोजें या सक्रिय / निष्क्रिय सप्लायर देखें।</p>
            </div>
        </div>
        <div class="supplier-filters">
            <label class="supplier-search-field">
                <i class="ti ti-search" aria-hidden="true"></i>
                <input class="form-control" type="search" placeholder="सप्लायर का नाम खोजें" aria-label="सप्लायर का नाम खोजें" data-supplier-search>
            </label>
            <select class="form-select supplier-status-filter" aria-label="सप्लायर की स्थिति" data-supplier-status>
                <option value="active">सक्रिय सप्लायर</option>
                <option value="inactive">निष्क्रिय सप्लायर</option>
                <option value="all">सभी सप्लायर</option>
            </select>
        </div>
        <div class="supplier-desktop-table" data-supplier-table aria-live="polite"></div>
        <div class="supplier-mobile-list" data-supplier-mobile-list aria-live="polite"></div>
    </section>
</div>
@endsection

@push('drawers')
<x-ui.action-drawer id="supplier-action-drawer" title="नया सप्लायर">
    <div data-supplier-drawer-content></div>
    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-supplier-drawer-close>बंद करें</button>
    </x-slot:footer>
</x-ui.action-drawer>
@endpush
