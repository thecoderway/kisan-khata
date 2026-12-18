<?php

namespace App\Modules\Financial\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InterestCalculationItem;
use App\Models\LedgerEntry;
use App\Models\Sale;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CustomerLedgerController extends Controller
{
    public function show(Request $request, int $customer): JsonResponse
    {
        $customer = Customer::withTrashed()->findOrFail($customer);
        abort_unless(! $customer->trashed() || $customer->hasFinancialHistory(), 404);
        Gate::authorize('viewCustomerLedger', $customer);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $groupExpression = <<<'SQL'
            CASE
                WHEN payment_id IS NOT NULL AND entry_kind IN ('PAYMENT', 'REVERSAL')
                    THEN CONCAT(entry_kind, ':', payment_id)
                WHEN payment_id IS NULL AND entry_kind IN ('INTEREST', 'CAPITALIZATION')
                    THEN CONCAT(entry_kind, ':', financial_transaction_id, ':', effective_date)
                ELSE CONCAT('ledger:', id)
            END
            SQL;

        // Group allocation-level entries in MySQL before applying LIMIT/OFFSET.
        // Payment/reversal allocations and same-run interest postings therefore
        // remain one display row even when their source entries span many records.
        $groupedQuery = DB::table('ledger_entries')
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('effective_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('effective_date', '<=', $filters['to']))
            ->selectRaw($groupExpression.' AS group_key')
            ->selectRaw('
                MIN(effective_date) AS effective_date,
                MIN(financial_transaction_id) AS financial_transaction_id,
                MIN(sequence_number) AS sequence_number,
                MIN(id) AS first_entry_id
            ')
            ->groupBy('group_key');

        $total = DB::query()->fromSub(clone $groupedQuery, 'ledger_groups')->count();
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);

        $pageGroups = DB::query()
            ->fromSub(clone $groupedQuery, 'ledger_groups')
            ->select('ledger_groups.*')
            ->orderBy('effective_date')
            ->orderBy('financial_transaction_id')
            ->orderBy('sequence_number')
            ->orderBy('first_entry_id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $pageGroupKeys = $pageGroups->pluck('group_key')->all();
        $entries = collect();

        if ($pageGroupKeys !== []) {
            $entries = LedgerEntry::query()
                ->with('payment:id,payment_number,payment_type,payment_method,description')
                ->where('shop_id', $customer->shop_id)
                ->where('customer_id', $customer->getKey())
                ->whereIn(DB::raw($groupExpression), $pageGroupKeys)
                ->orderBy('effective_date')
                ->orderBy('financial_transaction_id')
                ->orderBy('sequence_number')
                ->orderBy('id')
                ->get();
        }

        $entriesByGroup = $entries->groupBy(fn (LedgerEntry $entry): string => $this->groupKey($entry));
        $interestEntryIds = $entries
            ->where('entry_kind', 'INTEREST')
            ->pluck('id')
            ->all();

        $interestItemsByLedgerEntry = $interestEntryIds === []
            ? collect()
            : InterestCalculationItem::query()
                ->where('shop_id', $customer->shop_id)
                ->where('customer_id', $customer->getKey())
                ->whereIn('ledger_entry_id', $interestEntryIds)
                ->get([
                    'ledger_entry_id', 'sale_id', 'interval_start_date',
                    'interval_end_date_exclusive', 'actual_days',
                    'eligible_principal_basis', 'posted_interest',
                ])
                ->groupBy('ledger_entry_id');

        $saleIdsForDisplay = $entries->pluck('sale_id')
            ->merge($interestItemsByLedgerEntry->flatten()->pluck('sale_id'))
            ->filter()
            ->unique()
            ->values();

        $saleNumbersById = $saleIdsForDisplay->isEmpty()
            ? collect()
            : Sale::query()->whereIn('id', $saleIdsForDisplay)->pluck('sale_number', 'id');
        $salePaymentChoicesById = $saleIdsForDisplay->isEmpty()
            ? collect()
            : Sale::query()->whereIn('id', $saleIdsForDisplay)->pluck('sale_payment_choice', 'id');

        if ($pageGroups->isNotEmpty()) {
            $firstGroup = $pageGroups->first();
            $openingBalance = $this->balanceBefore(
                $customer,
                $firstGroup->effective_date,
                (int) $firstGroup->financial_transaction_id,
                (int) $firstGroup->sequence_number,
                (int) $firstGroup->first_entry_id,
            );
        } elseif ($total > 0) {
            $lastGroup = DB::query()
                ->fromSub(clone $groupedQuery, 'ledger_groups')
                ->orderByDesc('effective_date')
                ->orderByDesc('financial_transaction_id')
                ->orderByDesc('sequence_number')
                ->orderByDesc('first_entry_id')
                ->first();

            $openingBalance = $this->balanceThroughGroup(
                $customer,
                $lastGroup->effective_date,
                (int) $lastGroup->financial_transaction_id,
                (int) $lastGroup->sequence_number,
                (int) $lastGroup->first_entry_id,
            );
        } else {
            $openingBalance = isset($filters['from'])
                ? $this->balanceBeforeDate($customer, $filters['from'])
                : ['principal' => '0.00', 'interest' => '0.00', 'total' => '0.00'];
        }

        $runningPrincipal = BigDecimal::of($openingBalance['principal']);
        $runningInterest = BigDecimal::of($openingBalance['interest']);
        $data = [];

        foreach ($pageGroups as $pageGroup) {
            $rawEntries = $entriesByGroup->get($pageGroup->group_key, collect());
            if ($rawEntries->isEmpty()) {
                continue;
            }

            $first = $rawEntries->first();
            $payment = $first->payment;
            $openingPrincipal = $runningPrincipal;
            $openingInterest = $runningInterest;
            $principalDebit = BigDecimal::zero();
            $principalCredit = BigDecimal::zero();
            $interestDebit = BigDecimal::zero();
            $interestCredit = BigDecimal::zero();
            $debit = BigDecimal::zero();
            $credit = BigDecimal::zero();

            foreach ($rawEntries as $entry) {
                $entryDebit = BigDecimal::of((string) $entry->debit_amount);
                $entryCredit = BigDecimal::of((string) $entry->credit_amount);
                $debit = $debit->plus($entryDebit);
                $credit = $credit->plus($entryCredit);

                if ($entry->component === 'PRINCIPAL') {
                    $principalDebit = $principalDebit->plus($entryDebit);
                    $principalCredit = $principalCredit->plus($entryCredit);
                } else {
                    $interestDebit = $interestDebit->plus($entryDebit);
                    $interestCredit = $interestCredit->plus($entryCredit);
                }
            }

            $runningPrincipal = $runningPrincipal->plus($principalDebit)->minus($principalCredit);
            $runningInterest = $runningInterest->plus($interestDebit)->minus($interestCredit);

            $components = $rawEntries->pluck('component')->unique()->values();
            $saleIds = $rawEntries->pluck('sale_id')->filter()->unique()->values();
            $interestItems = $rawEntries
                ->flatMap(fn (LedgerEntry $item) => $interestItemsByLedgerEntry->get($item->getKey(), collect()))
                ->values();

            if ($first->entry_kind === 'INTEREST' && $interestItems->isNotEmpty()) {
                $saleIds = $interestItems->pluck('sale_id')->filter()->unique()->values();
            }

            $saleBreakdown = $interestItems->map(fn (InterestCalculationItem $item): array => [
                'sale_id' => (int) $item->sale_id,
                'interval_start_date' => $item->interval_start_date?->toDateString(),
                'interval_end_date_exclusive' => $item->interval_end_date_exclusive?->toDateString(),
                'actual_days' => (int) $item->actual_days,
                'eligible_principal_basis' => (string) $item->eligible_principal_basis,
                'posted_interest' => (string) $item->posted_interest,
            ])->all();

            $data[] = [
                'id' => (int) $first->getKey(),
                'effective_date' => $first->effective_date->toDateString(),
                'entry_kind' => $rawEntries->count() > 1 && $first->payment_id !== null
                    ? ($first->entry_kind === 'REVERSAL' ? 'PAYMENT_REVERSAL' : 'PAYMENT')
                    : $first->entry_kind,
                'component' => $components->count() > 1 ? 'MIXED' : $first->component,
                'sale_id' => $saleIds->count() === 1 ? (int) $saleIds->first() : null,
                'sale_number' => $saleIds->count() === 1 ? $saleNumbersById->get((int) $saleIds->first()) : null,
                'sale_payment_choice' => $saleIds->count() === 1 ? $salePaymentChoicesById->get((int) $saleIds->first()) : null,
                'sale_ids' => $saleIds->map(fn ($id): int => (int) $id)->all(),
                'ledger_entry_ids' => $rawEntries->map(fn (LedgerEntry $item): int => (int) $item->getKey())->all(),
                'payment_id' => $first->payment_id,
                'payment_number' => $payment?->payment_number,
                'payment_type' => $payment?->payment_type,
                'payment_method' => $payment?->payment_method,
                'description' => $payment?->description,
                'allocation_count' => $rawEntries->count(),
                'sale_count' => $first->entry_kind === 'INTEREST' && $interestItems->isNotEmpty()
                    ? $interestItems->pluck('sale_id')->filter()->unique()->count()
                    : $saleIds->count(),
                'sale_breakdown' => $saleBreakdown,
                'debit' => (string) $debit->toScale(2),
                'credit' => (string) $credit->toScale(2),
                'principal_debit' => (string) $principalDebit->toScale(2),
                'principal_credit' => (string) $principalCredit->toScale(2),
                'interest_debit' => (string) $interestDebit->toScale(2),
                'interest_credit' => (string) $interestCredit->toScale(2),
                'principal_balance' => (string) $runningPrincipal->toScale(2),
                'interest_balance' => (string) $runningInterest->toScale(2),
                'total_balance' => (string) $runningPrincipal->plus($runningInterest)->toScale(2),
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'opening_balance' => $openingBalance,
                'current_balance' => $this->currentBalance($customer),
            ],
        ]);
    }

    private function groupKey(LedgerEntry $entry): string
    {
        if ($entry->payment_id !== null && in_array($entry->entry_kind, ['PAYMENT', 'REVERSAL'], true)) {
            return $entry->entry_kind.':'.$entry->payment_id;
        }

        if ($entry->payment_id === null && in_array($entry->entry_kind, ['INTEREST', 'CAPITALIZATION'], true)) {
            return $entry->entry_kind.':'.$entry->financial_transaction_id.':'.$entry->effective_date->toDateString();
        }

        return 'ledger:'.$entry->getKey();
    }

    private function balanceBefore(
        Customer $customer,
        string $date,
        int $transactionId,
        int $sequenceNumber,
        int $entryId,
    ): array {
        $totals = DB::table('ledger_entries')
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->whereRaw(
                '(effective_date, financial_transaction_id, sequence_number, id) < (?, ?, ?, ?)',
                [$date, $transactionId, $sequenceNumber, $entryId],
            )
            ->selectRaw("
                COALESCE(SUM(CASE WHEN component = 'PRINCIPAL' THEN debit_amount - credit_amount ELSE 0 END), 0) AS principal,
                COALESCE(SUM(CASE WHEN component = 'INTEREST' THEN debit_amount - credit_amount ELSE 0 END), 0) AS interest
            ")
            ->first();

        return $this->formatBalance($totals?->principal ?? 0, $totals?->interest ?? 0);
    }

    private function balanceThroughGroup(
        Customer $customer,
        string $date,
        int $transactionId,
        int $sequenceNumber,
        int $entryId,
    ): array {
        $totals = DB::table('ledger_entries')
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->whereRaw(
                '(effective_date, financial_transaction_id, sequence_number, id) <= (?, ?, ?, ?)',
                [$date, $transactionId, $sequenceNumber, $entryId],
            )
            ->selectRaw("
                COALESCE(SUM(CASE WHEN component = 'PRINCIPAL' THEN debit_amount - credit_amount ELSE 0 END), 0) AS principal,
                COALESCE(SUM(CASE WHEN component = 'INTEREST' THEN debit_amount - credit_amount ELSE 0 END), 0) AS interest
            ")
            ->first();

        return $this->formatBalance($totals?->principal ?? 0, $totals?->interest ?? 0);
    }

    private function balanceBeforeDate(Customer $customer, string $date): array
    {
        $totals = DB::table('ledger_entries')
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->whereDate('effective_date', '<', $date)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN component = 'PRINCIPAL' THEN debit_amount - credit_amount ELSE 0 END), 0) AS principal,
                COALESCE(SUM(CASE WHEN component = 'INTEREST' THEN debit_amount - credit_amount ELSE 0 END), 0) AS interest
            ")
            ->first();

        return $this->formatBalance($totals?->principal ?? 0, $totals?->interest ?? 0);
    }

    private function balanceThroughDate(Customer $customer, string $date): array
    {
        $totals = DB::table('ledger_entries')
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->whereDate('effective_date', '<=', $date)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN component = 'PRINCIPAL' THEN debit_amount - credit_amount ELSE 0 END), 0) AS principal,
                COALESCE(SUM(CASE WHEN component = 'INTEREST' THEN debit_amount - credit_amount ELSE 0 END), 0) AS interest
            ")
            ->first();

        return $this->formatBalance($totals?->principal ?? 0, $totals?->interest ?? 0);
    }

    private function currentBalance(Customer $customer): array
    {
        $totals = DB::table('ledger_entries')
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->selectRaw("
                COALESCE(SUM(CASE WHEN component = 'PRINCIPAL' THEN debit_amount - credit_amount ELSE 0 END), 0) AS principal,
                COALESCE(SUM(CASE WHEN component = 'INTEREST' THEN debit_amount - credit_amount ELSE 0 END), 0) AS interest
            ")
            ->first();

        return $this->formatBalance($totals?->principal ?? 0, $totals?->interest ?? 0);
    }

    private function formatBalance(mixed $principal, mixed $interest): array
    {
        $principal = BigDecimal::of((string) $principal)->toScale(2);
        $interest = BigDecimal::of((string) $interest)->toScale(2);

        return [
            'principal' => (string) $principal,
            'interest' => (string) $interest,
            'total' => (string) $principal->plus($interest)->toScale(2),
        ];
    }
}
