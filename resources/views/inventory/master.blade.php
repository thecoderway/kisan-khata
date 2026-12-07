@extends('layouts.app')

@section('title', $title)
@section('page-title', $title)

@section('content')
<div data-inventory-workspace="{{ $master }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · SETTINGS</span>
            <h1>{{ $title }}</h1>
            <p>{{ $master === 'categories' ? 'अपनी दुकान की उत्पाद श्रेणियाँ प्रबंधित करें।' : 'अपनी दुकान की माप इकाइयाँ प्रबंधित करें।' }}</p>
        </div>
        <button type="button" class="btn btn-primary kk-primary" {{ $master === 'categories' ? 'data-inventory-add-category' : 'data-inventory-add-unit' }}>
            <i class="ti ti-plus me-1"></i> {{ $master === 'categories' ? 'नई श्रेणी' : 'नई इकाई' }}
        </button>
    </div>
    <div id="inventory-feedback" class="mb-3" role="status" aria-live="polite"></div>
    <section class="content-card">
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
