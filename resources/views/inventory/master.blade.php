@extends('layouts.app')

@section('title', $title)
@section('page-title', $title)

@section('content')
<div data-inventory-workspace="{{ $master }}" class="{{ $master === 'categories' ? 'inventory-categories-page' : 'inventory-units-page' }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · SETTINGS</span>
            <h1>{{ $title }}</h1>
            <p>{{ $master === 'categories' ? 'उत्पादों को पहचानने और आसानी से खोजने के लिए उनकी श्रेणियाँ बनाएँ।' : 'उत्पाद का वजन, मात्रा या गिनती दर्ज करने के लिए इकाइयाँ रखें।' }}</p>
        </div>
        <button type="button" class="btn btn-primary kk-primary" {{ $master === 'categories' ? 'data-inventory-add-category' : 'data-inventory-add-unit' }}>
            <i class="ti ti-plus me-1"></i> {{ $master === 'categories' ? 'नई श्रेणी' : 'नई इकाई' }}
        </button>
    </div>
    <div id="inventory-feedback" class="mb-3" role="status" aria-live="polite"></div>
    <section class="content-card">
        <div class="content-card-header inventory-list-toolbar">
            <label class="inventory-search-field">
                <span class="form-label">खोजें</span>
                <input type="search" class="form-control" placeholder="{{ $master === 'categories' ? 'श्रेणी का नाम खोजें' : 'इकाई, कोड या समूह लिखें' }}" data-inventory-master-search>
            </label>
            <label class="inventory-status-field">
                <span class="form-label">{{ $master === 'categories' ? 'कौन-सी श्रेणियाँ दिखाएँ?' : 'कौन-सी इकाइयाँ दिखाएँ?' }}</span>
                <select class="form-select" data-inventory-master-status>
                    <option value="active">सक्रिय</option>
                    <option value="inactive">निष्क्रिय</option>
                    <option value="all">सभी</option>
                </select>
            </label>
        </div>
        <div class="table-responsive" {{ $master === 'categories' ? 'data-inventory-categories' : 'data-inventory-units' }}>
            <div class="p-3 text-secondary">लोड हो रहा है…</div>
        </div>
    </section>
</div>
@endsection

@push('drawers')
<x-ui.action-drawer id="inventory-action-drawer" title="{{ $title }}" width="wide">
    <div data-inventory-drawer-content></div>
    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-drawer-close>बंद करें</button>
        <button type="submit" form="inventory-entity-form" class="btn btn-primary kk-primary" data-inventory-save>सेव करें <i class="ti ti-check ms-1"></i></button>
    </x-slot:footer>
</x-ui.action-drawer>
@endpush
