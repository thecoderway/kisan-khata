<?php

namespace App\Modules\Auth\Presentation\Controllers;

use App\Models\CustomerAccount;
use App\Models\CustomerReturn;
use App\Models\Payment;
use App\Models\Sale;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class DashboardController
{
    public function __invoke(CurrentShop $currentShop): View
    {
        $shop = $currentShop->require();
        $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $monthStart = $now->startOfMonth()->toDateString();
        $monthEnd = $now->endOfMonth()->toDateString();

        $monthlySales = Sale::query()
            ->whereNotNull('posted_at')
            ->whereBetween('sale_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $monthlyDeposits = Payment::query()
            ->whereIn('payment_type', [
                Payment::TYPE_NORMAL,
                Payment::TYPE_SALE_DAY_AUTO,
            ])
            ->whereNotNull('posted_at')
            ->whereBetween('payment_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $monthlyReversals = Payment::query()
            ->where('payment_type', Payment::TYPE_REVERSAL)
            ->whereNotNull('posted_at')
            ->whereBetween('payment_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $todaySales = Sale::query()
            ->whereNotNull('posted_at')
            ->where('sale_date', $today)
            ->sum('amount');

        $todayCashSales = Sale::query()
            ->whereNotNull('posted_at')
            ->where('sale_date', $today)
            ->where('sale_payment_choice', Sale::PAYMENT_CHOICE_PAID)
            ->sum('amount');

        $todayCreditSales = Sale::query()
            ->whereNotNull('posted_at')
            ->where('sale_date', $today)
            ->where('sale_payment_choice', Sale::PAYMENT_CHOICE_UNPAID)
            ->sum('amount');

        $todayReturns = CustomerReturn::query()
            ->where('status', 'POSTED')
            ->whereNotNull('posted_at')
            ->where('return_date', $today)
            ->sum('return_amount');

        $todayCashRefunds = CustomerReturn::query()
            ->where('status', 'POSTED')
            ->whereNotNull('posted_at')
            ->where('return_date', $today)
            ->sum('cash_refund_amount');

        $todayCreditAdjustments = CustomerReturn::query()
            ->where('status', 'POSTED')
            ->whereNotNull('posted_at')
            ->where('return_date', $today)
            ->sum('credit_adjustment_amount');

        $todaySaleDayDeposits = Payment::query()
            ->where('payment_type', Payment::TYPE_SALE_DAY_AUTO)
            ->whereNotNull('posted_at')
            ->where('payment_date', $today)
            ->sum('amount');

        $todayNormalPayments = Payment::query()
            ->where('payment_type', Payment::TYPE_NORMAL)
            ->whereNotNull('posted_at')
            ->where('payment_date', $today)
            ->sum('amount');

        $todayReversals = Payment::query()
            ->where('payment_type', Payment::TYPE_REVERSAL)
            ->whereNotNull('posted_at')
            ->whereDate('payment_date', $today)
            ->sum('amount');

        $todayOldBalanceCollections = (float) $todayNormalPayments - (float) $todayReversals;
        $todayNetDeposits = (float) $todaySaleDayDeposits + $todayOldBalanceCollections;

        $outstandingPrincipal = (float) CustomerAccount::query()->sum('principal_balance');
        $outstandingLateFee = (float) CustomerAccount::query()->sum('interest_balance');

        return view('dashboard', [
            'shop' => $shop,
            'dashboardDate' => $now->format('d-m-Y'),
            'dashboardTotals' => [
                'monthly_sales' => $monthlySales,
                'monthly_net_deposits' => (float) $monthlyDeposits - (float) $monthlyReversals,
                'today_sales' => (float) $todaySales,
                'today_cash_sales' => (float) $todayCashSales,
                'today_credit_sales' => (float) $todayCreditSales,
                'today_returns' => (float) $todayReturns,
                'today_net_deposits' => $todayNetDeposits,
                'today_sale_day_deposits' => (float) $todaySaleDayDeposits,
                'today_old_balance_collections' => $todayOldBalanceCollections,
                'today_cash_refunds' => (float) $todayCashRefunds,
                'today_credit_adjustments' => (float) $todayCreditAdjustments,
                'outstanding_principal' => $outstandingPrincipal,
                'outstanding_late_fee' => $outstandingLateFee,
                'total_outstanding' => $outstandingPrincipal + $outstandingLateFee,
            ],
        ]);
    }
}
