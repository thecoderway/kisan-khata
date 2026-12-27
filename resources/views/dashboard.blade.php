@extends('layouts.app')

@section('title', 'डैशबोर्ड')
@section('page-title', 'डैशबोर्ड')

@section('content')
    <div class="page-heading dashboard-page-heading">
        <div>
            <span class="eyebrow">आपकी दुकान का हिसाब</span>
            <h1>नमस्ते, {{ auth()->user()->name }} जी!</h1>
            <p>यहाँ आपकी दुकान की बाकी रकम और इस महीने का काम एक नज़र में दिखेगा।</p>
        </div>
    </div>

    <section class="dashboard-financial-grid" aria-label="दुकान का वित्तीय सारांश">
        <article class="dashboard-financial-card dashboard-financial-card--balance">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-wallet"></i></span>
                <span class="dashboard-financial-period">अभी बाकी</span>
            </div>
            <p>ग्राहकों से कुल बाकी</p>
            <strong>₹{{ number_format((float) $dashboardTotals['total_outstanding'], 2) }}</strong>

            <div class="dashboard-balance-breakdown">
                <div>
                    <span>मूलधन बाकी</span>
                    <strong>₹{{ number_format((float) $dashboardTotals['outstanding_principal'], 2) }}</strong>
                </div>
                <div>
                    <span>जोड़ी गई लेट फीस बाकी</span>
                    <strong>₹{{ number_format((float) $dashboardTotals['outstanding_late_fee'], 2) }}</strong>
                </div>
            </div>
            <small class="dashboard-financial-note">लेट फीस में केवल पहले से खाते में जोड़ी गई रकम शामिल है।</small>
        </article>

        <article class="dashboard-financial-card">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-receipt"></i></span>
                <span class="dashboard-financial-period">इस महीने</span>
            </div>
            <p>बिक्री</p>
            <strong>₹{{ number_format((float) $dashboardTotals['monthly_sales'], 2) }}</strong>
            <small class="dashboard-financial-note">इस महीने की कुल बिक्री। यह मुनाफा नहीं है।</small>
        </article>

        <article class="dashboard-financial-card">
            <div class="dashboard-financial-card-top">
                <span class="dashboard-financial-icon"><i class="ti ti-cash"></i></span>
                <span class="dashboard-financial-period">इस महीने</span>
            </div>
            <p>मिला हुआ पैसा</p>
            <strong>₹{{ number_format((float) $dashboardTotals['monthly_net_deposits'], 2) }}</strong>
            <small class="dashboard-financial-note">बिक्री के समय और बाद में मिली जमा, रिवर्स जमा घटाकर। यह हाथ की नकदी नहीं है।</small>
        </article>
    </section>
@endsection
