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

    <section class="dashboard-balance-summary" aria-label="ग्राहकों से कुल बाकी का सारांश">
        <div class="dashboard-balance-summary-main">
            <span class="dashboard-balance-summary-icon"><i class="ti ti-wallet"></i></span>
            <div class="dashboard-balance-summary-total">
                <div class="dashboard-balance-summary-heading">
                    <span>ग्राहकों से कुल बाकी</span>
                    <span class="dashboard-balance-summary-period">अभी बाकी</span>
                </div>
                <strong>₹{{ number_format((float) $dashboardTotals['total_outstanding'], 2) }}</strong>
            </div>
        </div>

        <div class="dashboard-balance-summary-breakdown">
            <div>
                <span>मूलधन बाकी</span>
                <strong>₹{{ number_format((float) $dashboardTotals['outstanding_principal'], 2) }}</strong>
            </div>
            <div>
                <span>जोड़ी गई लेट फीस बाकी</span>
                <strong>₹{{ number_format((float) $dashboardTotals['outstanding_late_fee'], 2) }}</strong>
            </div>
        </div>

        <small class="dashboard-balance-summary-note">लेट फीस में केवल पहले से खाते में जोड़ी गई रकम शामिल है।</small>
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

    <section class="dashboard-operations-section" aria-label="दुकान के जरूरी काम">
        <div class="dashboard-section-heading">
            <div>
                <h2>दुकान पर ध्यान दें</h2>
                <p>बकाया और माल की जरूरी जानकारी</p>
            </div>
        </div>

        <div class="dashboard-operations-grid">
            <article class="dashboard-operations-panel dashboard-operations-panel--dues">
                <div class="dashboard-operations-panel-heading">
                    <span class="dashboard-operations-icon"><i class="ti ti-users"></i></span>
                    <div>
                        <h3>बकाया वाले ग्राहक</h3>
                        <p>{{ number_format($businessOverview['debtor_count']) }} ग्राहकों से पैसा लेना बाकी</p>
                    </div>
                </div>

                @if ($businessOverview['top_debtors']->isNotEmpty())
                    <div class="dashboard-operations-list">
                        @foreach ($businessOverview['top_debtors'] as $debtor)
                            <a class="dashboard-operations-row" href="{{ route('customers.show', $debtor->id) }}">
                                <span class="dashboard-operations-row-main">
                                    <strong>{{ $debtor->name_hi ?: $debtor->name_original ?: $debtor->name_en }}</strong>
                                    <small>{{ $debtor->mobile ?: 'मोबाइल नंबर नहीं' }}</small>
                                </span>
                                <span class="dashboard-operations-amount">
                                    ₹{{ number_format((float) $debtor->total_payable, 2) }}
                                    <i class="ti ti-chevron-right"></i>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="dashboard-operations-empty">
                        <i class="ti ti-circle-check"></i>
                        <strong>कोई बकाया नहीं</strong>
                        <span>फिलहाल किसी ग्राहक से पैसा लेना बाकी नहीं है।</span>
                    </div>
                @endif

                <a class="dashboard-operations-footer-link" href="{{ route('customers.index', ['status' => 'active']) }}">
                    सभी ग्राहक देखें <i class="ti ti-arrow-right"></i>
                </a>
            </article>

            <article class="dashboard-operations-panel dashboard-operations-panel--stock">
                <div class="dashboard-operations-panel-heading">
                    <span class="dashboard-operations-icon dashboard-operations-icon--stock"><i class="ti ti-package"></i></span>
                    <div>
                        <h3>माल की स्थिति</h3>
                        <p>कहाँ माल मँगाना है और किसकी expiry देखनी है</p>
                    </div>
                </div>

                <div class="dashboard-stock-alerts">
                    <section class="dashboard-stock-alert dashboard-stock-alert--danger" aria-labelledby="dashboard-stock-out-title">
                        <div class="dashboard-stock-alert-heading">
                            <div>
                                <h4 id="dashboard-stock-out-title">स्टॉक खत्म</h4>
                                <p>{{ number_format($businessOverview['out_of_stock_count']) }} सक्रिय उत्पाद जिनका उपयोग योग्य उपलब्ध स्टॉक शून्य है।</p>
                            </div>
                            <strong class="dashboard-stock-alert-count">{{ number_format($businessOverview['out_of_stock_count']) }}</strong>
                        </div>
                        @if ($businessOverview['out_of_stock_products']->isNotEmpty())
                            <div class="dashboard-operations-list">
                                @foreach ($businessOverview['out_of_stock_products']->take(3) as $product)
                                    <a class="dashboard-operations-row" href="{{ route('inventory.stock') }}">
                                        <span class="dashboard-operations-row-main">
                                            <strong>{{ $product->name }}</strong>
                                            <small>{{ $product->unit_name ?: 'इकाई उपलब्ध नहीं' }}</small>
                                        </span>
                                        <span class="dashboard-stock-alert-value dashboard-stock-alert-value--danger">0 उपलब्ध</span>
                                    </a>
                                @endforeach
                            </div>
                            @if ($businessOverview['out_of_stock_count'] > 3)
                                <details class="dashboard-stock-more">
                                    <summary>और {{ number_format(min($businessOverview['out_of_stock_count'], $businessOverview['out_of_stock_products']->count()) - 3) }} उत्पाद देखें</summary>
                                    <div class="dashboard-operations-list">
                                        @foreach ($businessOverview['out_of_stock_products']->slice(3) as $product)
                                            <a class="dashboard-operations-row" href="{{ route('inventory.stock') }}">
                                                <span class="dashboard-operations-row-main">
                                                    <strong>{{ $product->name }}</strong>
                                                    <small>{{ $product->unit_name ?: 'इकाई उपलब्ध नहीं' }}</small>
                                                </span>
                                                <span class="dashboard-stock-alert-value dashboard-stock-alert-value--danger">0 उपलब्ध</span>
                                            </a>
                                        @endforeach
                                    </div>
                                    @if ($businessOverview['out_of_stock_count'] > $businessOverview['out_of_stock_products']->count())
                                        <a class="dashboard-stock-more-link" href="{{ route('inventory.stock') }}">बाकी उत्पाद पूरा स्टॉक में देखें</a>
                                    @endif
                                </details>
                            @endif
                        @endif
                    </section>

                    <section class="dashboard-stock-alert dashboard-stock-alert--warning" aria-labelledby="dashboard-stock-low-title">
                        <div class="dashboard-stock-alert-heading">
                            <div>
                                <h4 id="dashboard-stock-low-title">कम स्टॉक</h4>
                                <p>{{ number_format($businessOverview['low_stock_count']) }} सक्रिय उत्पाद जिनका उपलब्ध स्टॉक तय न्यूनतम मात्रा के बराबर या उससे कम है।</p>
                            </div>
                            <strong class="dashboard-stock-alert-count">{{ number_format($businessOverview['low_stock_count']) }}</strong>
                        </div>
                        @if ($businessOverview['low_stock_products']->isNotEmpty())
                            <div class="dashboard-operations-list">
                                @foreach ($businessOverview['low_stock_products']->take(3) as $product)
                                    <a class="dashboard-operations-row" href="{{ route('inventory.stock') }}">
                                        <span class="dashboard-operations-row-main">
                                            <strong>{{ $product->name }}</strong>
                                            <small>न्यूनतम {{ number_format((float) $product->minimum_stock_qty, 3) }} {{ $product->unit_name }}</small>
                                        </span>
                                        <span class="dashboard-stock-alert-value dashboard-stock-alert-value--warning">{{ number_format((float) $product->available_quantity, 3) }} {{ $product->unit_name }}</span>
                                    </a>
                                @endforeach
                            </div>
                            @if ($businessOverview['low_stock_count'] > 3)
                                <details class="dashboard-stock-more">
                                    <summary>और {{ number_format(min($businessOverview['low_stock_count'], $businessOverview['low_stock_products']->count()) - 3) }} उत्पाद देखें</summary>
                                    <div class="dashboard-operations-list">
                                        @foreach ($businessOverview['low_stock_products']->slice(3) as $product)
                                            <a class="dashboard-operations-row" href="{{ route('inventory.stock') }}">
                                                <span class="dashboard-operations-row-main">
                                                    <strong>{{ $product->name }}</strong>
                                                    <small>न्यूनतम {{ number_format((float) $product->minimum_stock_qty, 3) }} {{ $product->unit_name }}</small>
                                                </span>
                                                <span class="dashboard-stock-alert-value dashboard-stock-alert-value--warning">{{ number_format((float) $product->available_quantity, 3) }} {{ $product->unit_name }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                    @if ($businessOverview['low_stock_count'] > $businessOverview['low_stock_products']->count())
                                        <a class="dashboard-stock-more-link" href="{{ route('inventory.stock') }}">बाकी उत्पाद पूरा स्टॉक में देखें</a>
                                    @endif
                                </details>
                            @endif
                        @endif
                    </section>

                    <section class="dashboard-stock-alert dashboard-stock-alert--expiry" aria-labelledby="dashboard-stock-expiry-title">
                        <div class="dashboard-stock-alert-heading">
                            <div>
                                <h4 id="dashboard-stock-expiry-title">Expiry Alert</h4>
                                <p>{{ number_format($businessOverview['expiry_batch_count']) }} ऐसे बैच जिनमें माल बाकी है और expiry alert सीमा के अंदर है। Expire हो चुके बैच भी शामिल हैं।</p>
                            </div>
                            <strong class="dashboard-stock-alert-count">{{ number_format($businessOverview['expiry_batch_count']) }}</strong>
                        </div>
                        @if ($businessOverview['expiry_batches']->isNotEmpty())
                            <div class="dashboard-operations-list">
                                @foreach ($businessOverview['expiry_batches']->take(3) as $batch)
                                    <a class="dashboard-operations-row" href="{{ route('inventory.stock') }}">
                                        <span class="dashboard-operations-row-main">
                                            <strong>{{ $batch->product_name }}</strong>
                                            <small>{{ $batch->batch_code ?: 'बैच नंबर नहीं' }} · {{ number_format((float) $batch->remaining_qty, 3) }} {{ $batch->unit_name }}</small>
                                        </span>
                                        <span class="dashboard-stock-alert-value {{ $batch->expiry_status === 'expired' ? 'dashboard-stock-alert-value--danger' : 'dashboard-stock-alert-value--warning' }}">
                                            {{ $batch->expiry_status === 'expired' ? 'समय निकल गया' : 'जल्द समाप्त' }} · {{ \\Carbon\\CarbonImmutable::parse($batch->expiry_date)->format('d-m-Y') }}
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                            @if ($businessOverview['expiry_batch_count'] > 3)
                                <details class="dashboard-stock-more">
                                    <summary>और {{ number_format(min($businessOverview['expiry_batch_count'], $businessOverview['expiry_batches']->count()) - 3) }} बैच देखें</summary>
                                    <div class="dashboard-operations-list">
                                        @foreach ($businessOverview['expiry_batches']->slice(3) as $batch)
                                            <a class="dashboard-operations-row" href="{{ route('inventory.stock') }}">
                                                <span class="dashboard-operations-row-main">
                                                    <strong>{{ $batch->product_name }}</strong>
                                                    <small>{{ $batch->batch_code ?: 'बैच नंबर नहीं' }} · {{ number_format((float) $batch->remaining_qty, 3) }} {{ $batch->unit_name }}</small>
                                                </span>
                                                <span class="dashboard-stock-alert-value {{ $batch->expiry_status === 'expired' ? 'dashboard-stock-alert-value--danger' : 'dashboard-stock-alert-value--warning' }}">
                                                    {{ $batch->expiry_status === 'expired' ? 'समय निकल गया' : 'जल्द समाप्त' }} · {{ \\Carbon\\CarbonImmutable::parse($batch->expiry_date)->format('d-m-Y') }}
                                                </span>
                                            </a>
                                        @endforeach
                                    </div>
                                    @if ($businessOverview['expiry_batch_count'] > $businessOverview['expiry_batches']->count())
                                        <a class="dashboard-stock-more-link" href="{{ route('inventory.stock') }}">बाकी बैच पूरा स्टॉक में देखें</a>
                                    @endif
                                </details>
                            @endif
                        @endif
                    </section>
                </div>

                @if ($businessOverview['low_stock_count'] === 0 && $businessOverview['out_of_stock_count'] === 0 && $businessOverview['expiry_batch_count'] === 0)
                    <div class="dashboard-operations-empty">
                        <i class="ti ti-circle-check"></i>
                        <strong>स्टॉक ठीक है</strong>
                        <span>फिलहाल कम स्टॉक, खत्म स्टॉक या Expiry Alert नहीं है।</span>
                    </div>
                @endif

                <a class="dashboard-operations-footer-link" href="{{ route('inventory.stock') }}">
                    पूरा स्टॉक देखें <i class="ti ti-arrow-right"></i>
                </a>
            </article>
        </div>
    </section>


@endsection
