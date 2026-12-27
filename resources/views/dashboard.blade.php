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

            <article class="dashboard-today-returns" aria-label="आज की माल वापसी का नकद और खाते में जमा विवरण">
                <div class="dashboard-today-sales-total">
                    <span class="dashboard-today-icon dashboard-today-icon--amber"><i class="ti ti-package-export"></i></span>
                    <div>
                        <p>आज की कुल माल वापसी</p>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_returns'], 2) }}</strong>
                    </div>
                </div>

                <div class="dashboard-today-sales-split">
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--cash">
                        <span><i class="ti ti-cash"></i> नकद वापस</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_cash_refunds'], 2) }}</strong>
                        <small>ग्राहक को लौटाई गई नकद रकम</small>
                    </div>
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--credit">
                        <span><i class="ti ti-wallet"></i> खाते में जमा</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_credit_adjustments'], 2) }}</strong>
                        <small>ग्राहक के खाते में समायोजित रकम</small>
                    </div>
                </div>

                <div class="dashboard-today-sales-bar" role="img" aria-label="नकद वापसी और खाते में जमा रकम का अनुपात">
                    @php
                        $todayReturnsTotal = (float) $dashboardTotals['today_returns'];
                        $todayCashRefundPercent = $todayReturnsTotal > 0
                            ? ((float) $dashboardTotals['today_cash_refunds'] / $todayReturnsTotal) * 100
                            : 0;
                    @endphp
                    <span class="dashboard-today-sales-bar-cash" style="width: {{ $todayCashRefundPercent }}%"></span>
                    <span class="dashboard-today-sales-bar-credit" style="width: {{ 100 - $todayCashRefundPercent }}%"></span>
                </div>
                <small class="dashboard-today-sales-note">नकद वापस + खाते में जमा = आज की कुल माल वापसी।</small>
            </article>

            <article class="dashboard-today-deposits" aria-label="आज मिले पैसे का बिक्री और पुराने बकाये के अनुसार विवरण">
                <div class="dashboard-today-sales-total">
                    <span class="dashboard-today-icon dashboard-today-icon--blue"><i class="ti ti-cash"></i></span>
                    <div>
                        <p>आज कुल पैसा मिला</p>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_net_deposits'], 2) }}</strong>
                    </div>
                </div>

                <div class="dashboard-today-sales-split">
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--cash">
                        <span><i class="ti ti-shopping-cart"></i> बिक्री के साथ नगद जमा</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_sale_day_deposits'], 2) }}</strong>
                        <small>आज की बिक्री के समय मिला पैसा</small>
                    </div>
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--credit">
                        <span><i class="ti ti-wallet"></i> पुराने बकाये की वसूली</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['today_old_balance_collections'], 2) }}</strong>
                        <small>पहले की उधारी पर मिला पैसा</small>
                    </div>
                </div>

                <div class="dashboard-today-sales-bar" role="img" aria-label="बिक्री के साथ जमा और पुराने बकाये की वसूली का अनुपात">
                    @php
                        $todayDepositsTotal = (float) $dashboardTotals['today_net_deposits'];
                        $todaySaleDayDepositPercent = $todayDepositsTotal > 0
                            ? ((float) $dashboardTotals['today_sale_day_deposits'] / $todayDepositsTotal) * 100
                            : 0;
                    @endphp
                    <span class="dashboard-today-sales-bar-cash" style="width: {{ $todaySaleDayDepositPercent }}%"></span>
                    <span class="dashboard-today-sales-bar-credit" style="width: {{ 100 - $todaySaleDayDepositPercent }}%"></span>
                </div>
                <small class="dashboard-today-sales-note">दोनों हिस्सों का जोड़ ही आज मिला कुल पैसा है। जमा में रिवर्स की गई रकम घटाई गई है।</small>
            </article>
        </div>
        <p class="dashboard-today-note">ये आज के काम का हिसाब है। जमा और रिफंड को जोड़कर हाथ की नकदी न समझें।</p>
    </section>

    <section class="dashboard-today-section" aria-labelledby="dashboard-monthly-title">
        <div class="dashboard-section-heading">
            <div>
                <h2 id="dashboard-monthly-title">इस महीने का काम</h2>
                <p>{{ $dashboardMonthStartDate }} से {{ $dashboardDate }} तक का हिसाब</p>
            </div>
            <span class="dashboard-today-label"><i class="ti ti-calendar-month"></i> इस महीने</span>
        </div>

        <div class="dashboard-today-grid">
            <article class="dashboard-today-sales" aria-label="इस महीने की बिक्री का नकद और उधार विवरण">
                <div class="dashboard-today-sales-total">
                    <span class="dashboard-today-icon"><i class="ti ti-shopping-cart"></i></span>
                    <div>
                        <p>इस महीने की कुल बिक्री</p>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_sales'], 2) }}</strong>
                    </div>
                </div>

                <div class="dashboard-today-sales-split">
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--cash">
                        <span><i class="ti ti-cash"></i> नकद बिक्री</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_cash_sales'], 2) }}</strong>
                        <small>बिक्री के समय मिला पैसा</small>
                    </div>
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--credit">
                        <span><i class="ti ti-bookmark"></i> उधार बिक्री</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_credit_sales'], 2) }}</strong>
                        <small>ग्राहक के खाते में बाकी</small>
                    </div>
                </div>

                <div class="dashboard-today-sales-bar" role="img" aria-label="इस महीने की नकद और उधार बिक्री का अनुपात">
                    @php
                        $monthlySalesTotal = (float) $dashboardTotals['monthly_sales'];
                        $monthlyCashPercent = $monthlySalesTotal > 0
                            ? ((float) $dashboardTotals['monthly_cash_sales'] / $monthlySalesTotal) * 100
                            : 0;
                    @endphp
                    <span class="dashboard-today-sales-bar-cash" style="width: {{ $monthlyCashPercent }}%"></span>
                    <span class="dashboard-today-sales-bar-credit" style="width: {{ 100 - $monthlyCashPercent }}%"></span>
                </div>
                <small class="dashboard-today-sales-note">नकद बिक्री + उधार बिक्री = इस महीने की कुल बिक्री। बाद में मिली वसूली नकद बिक्री में नहीं जुड़ती।</small>
            </article>

            <article class="dashboard-today-returns" aria-label="इस महीने की माल वापसी का नकद और खाते में जमा विवरण">
                <div class="dashboard-today-sales-total">
                    <span class="dashboard-today-icon dashboard-today-icon--amber"><i class="ti ti-package-export"></i></span>
                    <div>
                        <p>इस महीने की कुल माल वापसी</p>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_returns'], 2) }}</strong>
                    </div>
                </div>

                <div class="dashboard-today-sales-split">
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--cash">
                        <span><i class="ti ti-cash"></i> नकद वापस</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_cash_refunds'], 2) }}</strong>
                        <small>ग्राहक को लौटाई गई नकद रकम</small>
                    </div>
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--credit">
                        <span><i class="ti ti-wallet"></i> खाते में जमा</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_credit_adjustments'], 2) }}</strong>
                        <small>ग्राहक के खाते में समायोजित रकम</small>
                    </div>
                </div>

                <div class="dashboard-today-sales-bar" role="img" aria-label="इस महीने की नकद वापसी और खाते में जमा रकम का अनुपात">
                    @php
                        $monthlyReturnsTotal = (float) $dashboardTotals['monthly_returns'];
                        $monthlyCashRefundPercent = $monthlyReturnsTotal > 0
                            ? ((float) $dashboardTotals['monthly_cash_refunds'] / $monthlyReturnsTotal) * 100
                            : 0;
                    @endphp
                    <span class="dashboard-today-sales-bar-cash" style="width: {{ $monthlyCashRefundPercent }}%"></span>
                    <span class="dashboard-today-sales-bar-credit" style="width: {{ 100 - $monthlyCashRefundPercent }}%"></span>
                </div>
                <small class="dashboard-today-sales-note">नकद वापस + खाते में जमा = इस महीने की कुल माल वापसी।</small>
            </article>

            <article class="dashboard-today-deposits" aria-label="इस महीने मिले पैसे का बिक्री और पुराने बकाये के अनुसार विवरण">
                <div class="dashboard-today-sales-total">
                    <span class="dashboard-today-icon dashboard-today-icon--blue"><i class="ti ti-cash"></i></span>
                    <div>
                        <p>इस महीने कुल पैसा मिला</p>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_net_deposits'], 2) }}</strong>
                    </div>
                </div>

                <div class="dashboard-today-sales-split">
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--cash">
                        <span><i class="ti ti-shopping-cart"></i> बिक्री के साथ नगद जमा</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_sale_day_deposits'], 2) }}</strong>
                        <small>इस महीने की बिक्री के समय मिला पैसा</small>
                    </div>
                    <div class="dashboard-today-sales-type dashboard-today-sales-type--credit">
                        <span><i class="ti ti-wallet"></i> पुराने बकाये की वसूली</span>
                        <strong>₹{{ number_format((float) $dashboardTotals['monthly_old_balance_collections'], 2) }}</strong>
                        <small>पहले की उधारी पर मिला पैसा</small>
                    </div>
                </div>

                <div class="dashboard-today-sales-bar" role="img" aria-label="इस महीने बिक्री के साथ जमा और पुराने बकाये की वसूली का अनुपात">
                    @php
                        $monthlyDepositsTotal = (float) $dashboardTotals['monthly_net_deposits'];
                        $monthlySaleDayDepositPercent = $monthlyDepositsTotal > 0
                            ? ((float) $dashboardTotals['monthly_sale_day_deposits'] / $monthlyDepositsTotal) * 100
                            : 0;
                    @endphp
                    <span class="dashboard-today-sales-bar-cash" style="width: {{ $monthlySaleDayDepositPercent }}%"></span>
                    <span class="dashboard-today-sales-bar-credit" style="width: {{ 100 - $monthlySaleDayDepositPercent }}%"></span>
                </div>
                <small class="dashboard-today-sales-note">दोनों हिस्सों का जोड़ ही इस महीने मिला कुल पैसा है। जमा में रिवर्स की गई रकम घटाई गई है।</small>
            </article>
        </div>
        <p class="dashboard-today-note">यह महीने का काम है, मुनाफे या हाथ में मौजूद नकदी का हिसाब नहीं।</p>
    </section>

@endsection
