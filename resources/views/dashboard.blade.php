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

    <section class="dashboard-today-section" aria-labelledby="dashboard-today-title">
        <div class="dashboard-section-heading">
            <div>
                <h2 id="dashboard-today-title">आज का काम</h2>
                <p>आज की तारीख: {{ $dashboardDate }}</p>
            </div>
            <span class="dashboard-today-label"><i class="ti ti-calendar-event"></i> आज</span>
        </div>

        <div class="dashboard-today-grid">
            <article class="dashboard-today-sales" aria-label="आज की बिक्री का नकद और उधार विवरण">
                <div class="dashboard-today-sales-total">
                    <span class="dashboard-today-icon"><i class="ti ti-shopping-cart"></i></span>
                    <div>
                        <p>आज की कुल बिक्री</p>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_sales'], 2) }}</strong>
                    </div>
                </div>

                <div class="dashboard-today-sales-split">
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--cash">
                        <span><i class="ti ti-cash"></i> नकद बिक्री</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_cash_sales'], 2) }}</strong>
                        <small>बिक्री के समय मिला पैसा</small>
                </div>
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--credit">
                        <span><i class="ti ti-bookmark"></i> उधार बिक्री</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_credit_sales'], 2) }}</strong>
                        <small>ग्राहक के खाते में बाकी</small>
                </div>
                </div>

                <div class="dashboard-today-sales-bar" role="img" aria-label="नकद और उधार बिक्री का अनुपात">
                    @php
                        $todaySalesTotal = (float) $dashboardTotals['today_sales'];
                        $todayCashPercent = $todaySalesTotal > 0
                            ? ((float) $dashboardTotals['today_cash_sales'] / $todaySalesTotal) * 100
                            : 0;
                    @endphp
                    <span class="dashboard-today-sales-bar-cash" style="width: {{ $todayCashPercent }}%"></span>
                    <span class="dashboard-today-sales-bar-credit" style="width: {{ 100 - $todayCashPercent }}%"></span>
                </div>
                <small class="dashboard-today-sales-note">नकद बिक्री + उधार बिक्री = आज की कुल बिक्री। बाद में मिली वसूली यहाँ नकद बिक्री में नहीं जुड़ती।</small>
            </article>

            <article class="dashboard-today-card">
                <span class="dashboard-today-icon dashboard-today-icon--amber"><i class="ti ti-package-export"></i></span>
                <p>माल वापसी</p>
                <strong>₹{{ number_format((float) $dashboardTotals['today_returns'], 2) }}</strong>
                <small>आज ग्राहकों से वापस लिया गया माल</small>
            </article>

            <article class="dashboard-today-card">
                <span class="dashboard-today-icon dashboard-today-icon--blue"><i class="ti ti-cash"></i></span>
                <p>आज मिला पैसा</p>
                <strong>₹{{ number_format((float) $dashboardTotals['today_net_deposits'], 2) }}</strong>
                <small>बिक्री के साथ और बाद में मिली जमा, रिवर्स जमा घटाकर</small>
            </article>

            <article class="dashboard-today-card">
                <span class="dashboard-today-icon dashboard-today-icon--rose"><i class="ti ti-cash-off"></i></span>
                <p>ग्राहक को नकद लौटाया</p>
                <strong>₹{{ number_format((float) $dashboardTotals['today_cash_refunds'], 2) }}</strong>
                <small>आज की ग्राहक वापसी पर किया गया नकद रिफंड</small>
            </article>
        </div>
        <p class="dashboard-today-note">ये आज के काम का हिसाब है। जमा और रिफंड को जोड़कर हाथ की नकदी न समझें।</p>
    </section>
@endsection
