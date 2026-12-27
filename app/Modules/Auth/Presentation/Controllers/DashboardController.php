<?php

namespace App\Modules\Auth\Presentation\Controllers;

use App\Models\CustomerAccount;
use App\Models\CustomerReturn;
use App\Models\Payment;
use App\Models\Sale;
use App\Modules\Auth\Application\DashboardBusinessOverview;
use App\Tenancy\CurrentShop;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class DashboardController
{
    public function __invoke(CurrentShop $currentShop, DashboardBusinessOverview $businessOverview): View
    {
        $shop = $currentShop->require();
        $timezone = $shop->timezone ?: config('app.timezone', 'UTC');
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $monthStart = $now->startOfMonth()->toDateString();

        $monthlySales = Sale::query()
            ->whereNotNull('posted_at')
            ->whereBetween('sale_date', [$monthStart, $today])
            ->sum('amount');

        $monthlyCashSales = Sale::query()
            ->whereNotNull('posted_at')
            ->whereBetween('sale_date', [$monthStart, $today])
            ->where('sale_payment_choice', Sale::PAYMENT_CHOICE_PAID)
            ->sum('amount');

        $monthlyCreditSales = Sale::query()
            ->whereNotNull('posted_at')
            ->whereBetween('sale_date', [$monthStart, $today])
            ->where('sale_payment_choice', Sale::PAYMENT_CHOICE_UNPAID)
            ->sum('amount');

        $monthlyReturns = CustomerReturn::query()
            ->where('status', 'POSTED')
            ->whereNotNull('posted_at')
            ->whereBetween('return_date', [$monthStart, $today])
            ->sum('return_amount');

        $monthlyCashRefunds = CustomerReturn::query()
            ->where('status', 'POSTED')
            ->whereNotNull('posted_at')
            ->whereBetween('return_date', [$monthStart, $today])
            ->sum('cash_refund_amount');

        $monthlyCreditAdjustments = CustomerReturn::query()
            ->where('status', 'POSTED')
            ->whereNotNull('posted_at')
            ->whereBetween('return_date', [$monthStart, $today])
            ->sum('credit_adjustment_amount');

        $monthlySaleDayDeposits = Payment::query()
            ->where('payment_type', Payment::TYPE_SALE_DAY_AUTO)
            ->whereNotNull('posted_at')
            ->whereBetween('payment_date', [$monthStart, $today])
            ->sum('amount');

        $monthlyNormalPayments = Payment::query()
            ->where('payment_type', Payment::TYPE_NORMAL)
            ->whereNotNull('posted_at')
            ->whereBetween('payment_date', [$monthStart, $today])
            ->sum('amount');

        // Reversals are only permitted for NORMAL payments, and retain the
        // original payment_date so they offset the same monthly collection.
        $monthlyReversals = Payment::query()
            ->where('payment_type', Payment::TYPE_REVERSAL)
            ->whereNotNull('posted_at')
            ->whereBetween('payment_date', [$monthStart, $today])
            ->sum('amount');

        $monthlyOldBalanceCollections = (float) $monthlyNormalPayments - (float) $monthlyReversals;
        $monthlyNetDeposits = (float) $monthlySaleDayDeposits + $monthlyOldBalanceCollections;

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
            'dashboardMonthStartDate' => $now->startOfMonth()->format('d-m-Y'),
            'businessOverview' => $businessOverview->forCurrentShop(),
            'dashboardTotals' => [
                'monthly_sales' => (float) $monthlySales,
                'monthly_cash_sales' => (float) $monthlyCashSales,
                'monthly_credit_sales' => (float) $monthlyCreditSales,
                'monthly_returns' => (float) $monthlyReturns,
                'monthly_cash_refunds' => (float) $monthlyCashRefunds,
                'monthly_credit_adjustments' => (float) $monthlyCreditAdjustments,
                'monthly_net_deposits' => $monthlyNetDeposits,
                'monthly_sale_day_deposits' => (float) $monthlySaleDayDeposits,
                'monthly_old_balance_collections' => $monthlyOldBalanceCollections,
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
