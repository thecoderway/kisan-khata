@extends('layouts.app')

@section('title', 'डैशबोर्ड')
@section('page-title', 'डैशबोर्ड')

@section('content')
    <div class="page-heading dashboard-page-heading">
        <div>
            <span class="eyebrow">आपकी दुकान का हिसाब</span>
            <h1>नमस्ते, {{ auth()->user()->name }} जी!</h1>
            <p>ग्राहकों से मिलने वाली बाकी रकम और इस महीने का हिसाब।</p>
        </div>
    </div>

    <section class="dashboard-balance-summary" aria-label="ग्राहकों से कुल बाकी">
        <div class="dashboard-balance-summary__top">
            <div>
                <p>ग्राहकों से कुल बाकी</p>
                <small>सभी ग्राहकों से अभी कुल कितना लेना है</small>
            </div>
            <strong>₹{{ number_format((float) $dashboardTotals['total_outstanding'], 2) }}</strong>
        </div>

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
        <p class="dashboard-balance-note">लेट फीस में वही रकम शामिल है जो ग्राहकों के खाते में पहले से जोड़ी जा चुकी है। आगे की अनुमानित लेट फीस इसमें शामिल नहीं है।</p>
    </section>

    <section class="dashboard-period-section" aria-labelledby="dashboard-period-title">
        <h2 id="dashboard-period-title">इस महीने का हिसाब</h2>
        <div class="dashboard-period-grid">
            <article class="dashboard-financial-card">
                <div class="dashboard-financial-card-top">
                    <span class="dashboard-financial-icon"><i class="ti ti-receipt"></i></span>
                    <span class="dashboard-financial-period">इस महीने</span>
                </div>
                <p>इस महीने बिक्री</p>
                <strong>₹{{ number_format((float) $dashboardTotals['monthly_sales'], 2) }}</strong>
                <small>बिक्री की कुल रकम; यह मुनाफा नहीं है।</small>
            </article>

            <article class="dashboard-financial-card">
                <div class="dashboard-financial-card-top">
                    <span class="dashboard-financial-icon"><i class="ti ti-cash"></i></span>
                    <span class="dashboard-financial-period">इस महीने</span>
                </div>
                <p>इस महीने मिला पैसा</p>
                <strong>₹{{ number_format((float) $dashboardTotals['monthly_net_deposits'], 2) }}</strong>
                <small>बिक्री के समय और बाद में मिली जमा, रिवर्स जमा घटाकर। यह हाथ में बची नकदी नहीं है।</small>
            </article>
        </div>
    </section>
@endsection
