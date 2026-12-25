@extends('layouts.app')

@section('title', 'सप्लायर')
@section('page-title', 'सप्लायर')

@section('content')
<div class="inventory-suppliers-page" data-inventory-suppliers data-can-manage="{{ auth()->user()->can('create', App\\Modules\\Inventory\\Domain\\Models\\Product::class) ? '1' : '0' }}">
    <div class="page-heading">
        <div>
            <span class="eyebrow">INVENTORY · SUPPLIERS</span>
            <h1>सप्लायर</h1>
            <p>अपनी दुकान के सप्लायर की सूची और जानकारी प्रबंधित करें।</p>
        </div>
        @can('create', App\\Modules\\Inventory\\Domain\\Models\\Product::class)
            <button type="button" class="btn btn-primary" data-supplier-add><i class="ti ti-plus me-1"></i> नया सप्लायर</button>
        @endcan
    </div>

    <section class="content-card mb-3" data-supplier-editor hidden>
        <div class="content-card-header"><h2 class="h3 mb-0" data-supplier-editor-title>नया सप्लायर</h2></div>
        <form class="p-3" data-supplier-form>
            <label class="form-label" for="supplier-name">सप्लायर का नाम *</label>
            <input class="form-control" id="supplier-name" name="name" maxlength="160" required>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="submit" class="btn btn-primary">सेव करें</button>
                <button type="button" class="btn btn-outline-secondary" data-supplier-cancel>रद्द करें</button>
            </div>
        </form>
    </section>

    <section class="content-card">
        <div class="content-card-header"><div><h2 class="h3 mb-1">सप्लायर सूची</h2><p class="text-secondary mb-0 small">यहाँ अपनी दुकान के सभी सप्लायर देखें।</p></div></div>
        <div class="p-3 d-flex flex-wrap gap-2">
            <input class="form-control" style="max-width:320px" type="search" placeholder="सप्लायर खोजें" aria-label="सप्लायर खोजें" data-supplier-search>
            <select class="form-select" style="max-width:180px" aria-label="सप्लायर की स्थिति" data-supplier-status>
                <option value="active">सक्रिय</option><option value="inactive">निष्क्रिय</option><option value="all">सभी</option>
            </select>
        </div>
        <div class="table-responsive" data-supplier-table aria-live="polite"></div>
    </section>
</div>
@endsection
