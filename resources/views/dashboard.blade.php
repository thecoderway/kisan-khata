@extends('layouts.app')

@section('title', 'डैशबोर्ड')
@section('page-title', 'डैशबोर्ड')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">YOUR WORKSPACE</span>
            <h1>नमस्ते, {{ auth()->user()->name }} जी!</h1>
            <p>आपकी दुकान का वित्तीय सारांश।</p>
        </div>
        <span class="status-pill"><i class="ti ti-circle-check"></i> खाता सक्रिय</span>
    </div>

    <section class="dashboard-financial-grid" aria-label="दुकान का वित्तीय सारांश">
        <article class="dashboard-financial-card">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-receipt"></i></span>
                <span class="dashboard-financial-period">इस महीने</span>
            </div>
            <p>इस महीने की बिक्री</p>
            <strong>₹{{ number_format((float) $dashboardTotals['monthly_sales'], 2) }}</strong>
        </article>

        <article class="dashboard-financial-card">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-cash"></i></span>
                <span class="dashboard-financial-period">इस महीने</span>
            </div>
            <p>इस महीने कुल जमा</p>
            <strong>₹{{ number_format((float) $dashboardTotals['monthly_net_deposits'], 2) }}</strong>
            <small>रिवर्स जमा घटाने के बाद</small>
        </article>

        <article class="dashboard-financial-card">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-wallet"></i></span>
                <span class="dashboard-financial-period">वर्तमान बाकी</span>
            </div>
            <p>मूलधन में कुल बाकी</p>
            <strong>₹{{ number_format((float) $dashboardTotals['outstanding_principal'], 2) }}</strong>
            <small>बिक्री की बाकी उधारी + मूलधन में समायोजित बाकी लेट फीस</small>
        </article>

        <article class="dashboard-financial-card">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-percentage"></i></span>
                <span class="dashboard-financial-period">वर्तमान बाकी</span>
            </div>
            <p>लेट फीस बाकी</p>
            <strong>₹{{ number_format((float) $dashboardTotals['outstanding_late_fee'], 2) }}</strong>
            <small>सभी ग्राहकों की कुल लेट फीस</small>
        </article>
    </section>

    <section class="welcome-panel">
        <div class="welcome-icon"><i class="ti ti-building-store"></i></div>
        <div>
            <h2>{{ $shop->name }}</h2>
            <p>आपकी भूमिका: <strong>{{ ucfirst(auth()->user()->role) }}</strong></p>
        </div>
    </section>
@endsection
