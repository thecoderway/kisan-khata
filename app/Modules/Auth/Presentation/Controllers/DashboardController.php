<?php

namespace App\\Modules\\Auth\\Presentation\\Controllers;

use App\\Models\\CustomerAccount;
use App\\Models\\Payment;
use App\\Models\\Sale;
use App\\Tenancy\\CurrentShop;
use Carbon\\CarbonImmutable;
use Illuminate\\View\\View;

class DashboardController
{
    public function __invoke(CurrentShop $currentShop): View
    {
        $currentShop->require();

        $monthStart = CarbonImmutable::now()->startOfMonth()->toDateString();
        $monthEnd = CarbonImmutable::now()->endOfMonth()->toDateString();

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

        return view('dashboard', [
            'shop' => $currentShop->require(),
            'dashboardTotals' => [
                'monthly_sales' => $monthlySales,
                'monthly_net_deposits' => (float) $monthlyDeposits - (float) $monthlyReversals,
                'outstanding_principal' => CustomerAccount::query()->sum('principal_balance'),
                'outstanding_late_fee' => CustomerAccount::query()->sum('interest_balance'),
            ],
        ]);
    }
}
