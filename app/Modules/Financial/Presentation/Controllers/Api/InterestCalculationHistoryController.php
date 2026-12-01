<?php

namespace App\Modules\Financial\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InterestCalculationRun;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InterestCalculationHistoryController extends Controller
{
    public function index(Request $request, int $customer): JsonResponse
    {
        $customer = Customer::withTrashed()->findOrFail($customer);
        Gate::authorize('viewInterestCalculationHistory', $customer);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'trigger_type' => ['nullable', Rule::in(['CUSTOMER_PAYMENT', 'ANNUAL_AUTO_SETTLEMENT'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $runs = InterestCalculationRun::query()
            ->where('customer_id', $customer->getKey())
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('cutoff_date_exclusive', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('cutoff_date_exclusive', '<=', $filters['to']))
            ->when(isset($filters['trigger_type']), fn ($query) => $query->where('trigger_type', $filters['trigger_type']))
            ->withCount([
                'items',
                'items as charged_items_count' => fn ($query) => $query->where('posted_interest', '>', 0),
            ])
            ->withSum('items', 'posted_interest')
            ->with([
                'triggerPayment:id,payment_number,payment_date,amount,payment_type,reversal_of_payment_id,replacement_for_payment_id',
                'triggerPayment.reversedPayment:id,payment_number,payment_date,amount,payment_type',
                'triggerPayment.replacementForPayment:id,payment_number,payment_date,amount,payment_type',
                'settlementRun:id,settlement_date,status',
            ])
            ->orderByDesc('cutoff_date_exclusive')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20));

        $paymentDetails = $this->relatedPaymentsFor($runs->getCollection()->pluck('triggerPayment')->filter());

        return response()->json([
            'data' => $runs->getCollection()->map(fn (InterestCalculationRun $run): array => [
                'id' => (int) $run->getKey(),
                'trigger_type' => $run->trigger_type,
                'status' => $run->status,
                'cutoff_date_exclusive' => $run->cutoff_date_exclusive?->toDateString(),
                'started_at' => $run->started_at?->toIso8601String(),
                'completed_at' => $run->completed_at?->toIso8601String(),
                'items_count' => (int) $run->items_count,
                'charged_items_count' => (int) $run->charged_items_count,
                'posted_interest_total' => (string) ($run->items_sum_posted_interest ?? '0.00'),
                'payment' => $this->paymentDisplayData($run->triggerPayment, $paymentDetails),
                'settlement' => $run->settlementRun ? [
                    'id' => (int) $run->settlementRun->getKey(),
                    'date' => $run->settlementRun->settlement_date?->toDateString(),
                    'status' => $run->settlementRun->status,
                ] : null,
            ])->values(),
            'meta' => [
                'current_page' => $runs->currentPage(),
                'per_page' => $runs->perPage(),
                'total' => $runs->total(),
                'last_page' => $runs->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, int $customer, int $run): JsonResponse
    {
        $customer = Customer::withTrashed()->findOrFail($customer);
        Gate::authorize('viewInterestCalculationHistory', $customer);

        $calculationRun = InterestCalculationRun::query()
            ->where('customer_id', $customer->getKey())
            ->with([
                'triggerPayment:id,payment_number,payment_date,amount,payment_type,reversal_of_payment_id,replacement_for_payment_id',
                'triggerPayment.reversedPayment:id,payment_number,payment_date,amount,payment_type',
                'triggerPayment.replacementForPayment:id,payment_number,payment_date,amount,payment_type',
                'settlementRun:id,settlement_date,status',
                'items.sale:id,sale_number,sale_date,amount',
                'items.shopPolicyVersion:id,version_number,effective_from,effective_to,monthly_rate_percent,grace_days,capitalization_enabled,payment_waterfall',
                'items.customerPolicyVersion:id,version_number,effective_from,effective_to,monthly_rate_percent,capitalization_enabled',
                'items.ledgerEntry:id,effective_date,component,entry_kind,debit_amount,credit_amount',
                'items.sourceInterestLot:id,lot_type,lot_date,original_amount',
            ])
            ->findOrFail($run);

        $paymentDetails = $this->relatedPaymentsFor(collect([$calculationRun->triggerPayment])->filter());

        return response()->json([
            'data' => [
                'id' => (int) $calculationRun->getKey(),
                'trigger_type' => $calculationRun->trigger_type,
                'status' => $calculationRun->status,
                'cutoff_date_exclusive' => $calculationRun->cutoff_date_exclusive?->toDateString(),
                'started_at' => $calculationRun->started_at?->toIso8601String(),
                'completed_at' => $calculationRun->completed_at?->toIso8601String(),
                'payment' => $this->paymentDisplayData($calculationRun->triggerPayment, $paymentDetails),
                'settlement' => $calculationRun->settlementRun ? [
                    'id' => (int) $calculationRun->settlementRun->getKey(),
                    'date' => $calculationRun->settlementRun->settlement_date?->toDateString(),
                    'status' => $calculationRun->settlementRun->status,
                ] : null,
                'items' => $calculationRun->items->map(fn ($item): array => [
                    'id' => (int) $item->getKey(),
                    'sale' => $item->sale ? [
                        'id' => (int) $item->sale->getKey(),
                        'number' => $item->sale->sale_number,
                        'date' => $item->sale->sale_date?->toDateString(),
                        'amount' => (string) $item->sale->amount,
                    ] : null,
                    'interval_start_date' => $item->interval_start_date?->toDateString(),
                    'interval_end_date_exclusive' => $item->interval_end_date_exclusive?->toDateString(),
                    'actual_days' => (int) $item->actual_days,
                    'grace_days_applied' => (int) $item->grace_days_applied,
                    'monthly_rate_percent' => (string) $item->monthly_rate_percent,
                    'eligible_principal_basis' => (string) $item->eligible_principal_basis,
                    'unrounded_interest' => (string) $item->unrounded_interest,
                    'posted_interest' => (string) $item->posted_interest,
                    'capitalization_enabled' => (bool) $item->capitalization_enabled,
                    'shop_policy' => $item->shopPolicyVersion ? [
                        'version' => (int) $item->shopPolicyVersion->version_number,
                        'effective_from' => $item->shopPolicyVersion->effective_from?->toDateString(),
                        'effective_to' => $item->shopPolicyVersion->effective_to?->toDateString(),
                        'monthly_rate_percent' => (string) $item->shopPolicyVersion->monthly_rate_percent,
                        'capitalization_enabled' => (bool) $item->shopPolicyVersion->capitalization_enabled,
                        'grace_days' => (int) $item->shopPolicyVersion->grace_days,
                        'payment_waterfall' => $item->shopPolicyVersion->payment_waterfall,
                    ] : null,
                    'customer_policy' => $item->customerPolicyVersion ? [
                        'version' => (int) $item->customerPolicyVersion->version_number,
                        'effective_from' => $item->customerPolicyVersion->effective_from?->toDateString(),
                        'effective_to' => $item->customerPolicyVersion->effective_to?->toDateString(),
                        'monthly_rate_percent' => $item->customerPolicyVersion->monthly_rate_percent === null ? null : (string) $item->customerPolicyVersion->monthly_rate_percent,
                        'capitalization_enabled' => $item->customerPolicyVersion->capitalization_enabled === null ? null : (bool) $item->customerPolicyVersion->capitalization_enabled,
                    ] : null,
                    'ledger_entry' => $item->ledgerEntry ? [
                        'id' => (int) $item->ledgerEntry->getKey(),
                        'date' => $item->ledgerEntry->effective_date?->toDateString(),
                        'component' => $item->ledgerEntry->component,
                        'entry_kind' => $item->ledgerEntry->entry_kind,
                        'debit' => (string) $item->ledgerEntry->debit_amount,
                        'credit' => (string) $item->ledgerEntry->credit_amount,
                    ] : null,
                    'source_interest_lot' => $item->sourceInterestLot ? [
                        'id' => (int) $item->sourceInterestLot->getKey(),
                        'type' => $item->sourceInterestLot->lot_type,
                        'date' => $item->sourceInterestLot->lot_date?->toDateString(),
                        'original_amount' => (string) $item->sourceInterestLot->original_amount,
                    ] : null,
                ])->values(),
            ],
        ]);
    }
    /**
     * @param  iterable<Payment|null>  $payments
     * @return array{reversals:\\Illuminate\\Support\\Collection,replacements:\\Illuminate\\Support\\Collection}
     */
    private function relatedPaymentsFor(iterable $payments): array
    {
        $paymentIds = collect($payments)->filter()->map(fn (Payment $payment): int => (int) $payment->getKey())->unique()->values();

        $related = $paymentIds->isEmpty()
            ? collect()
            : Payment::query()
                ->where(fn ($query) => $query
                    ->whereIn('reversal_of_payment_id', $paymentIds)
                    ->orWhereIn('replacement_for_payment_id', $paymentIds))
                ->get([
                    'id', 'payment_number', 'payment_date', 'amount', 'payment_type',
                    'reversal_of_payment_id', 'replacement_for_payment_id',
                ]);

        return [
            'reversals' => $related->whereNotNull('reversal_of_payment_id')->keyBy('reversal_of_payment_id'),
            'replacements' => $related->whereNotNull('replacement_for_payment_id')->keyBy('replacement_for_payment_id'),
        ];
    }

    private function paymentDisplayData(?Payment $payment, array $related): ?array
    {
        if ($payment === null) {
            return null;
        }

        $reversal = $related['reversals']->get((int) $payment->getKey());
        $replacement = $related['replacements']->get((int) $payment->getKey());
        $original = $payment->payment_type === Payment::TYPE_REVERSAL
            ? $payment->reversedPayment
            : ($payment->replacement_for_payment_id ? $payment->replacementForPayment : null);

        $status = match (true) {
            $payment->payment_type === Payment::TYPE_REVERSAL => 'REVERSAL',
            $payment->payment_type === Payment::TYPE_SALE_DAY_AUTO => 'SALE_DAY_AUTO',
            $payment->replacement_for_payment_id !== null => 'REPLACEMENT',
            $replacement !== null => 'REPLACED',
            $reversal !== null => 'REVERSED',
            default => 'NORMAL',
        };

        return [
            'id' => (int) $payment->getKey(),
            'number' => $payment->payment_number,
            'date' => $payment->payment_date?->toDateString(),
            'amount' => (string) $payment->amount,
            'payment_type' => $payment->payment_type,
            'status' => $status,
            'reversal' => $reversal ? $this->paymentReference($reversal) : null,
            'replacement' => $replacement ? $this->paymentReference($replacement) : null,
            'original' => $original ? $this->paymentReference($original) : null,
        ];
    }

    private function paymentReference(Payment $payment): array
    {
        return [
            'id' => (int) $payment->getKey(),
            'number' => $payment->payment_number,
            'date' => $payment->payment_date?->toDateString(),
            'amount' => (string) $payment->amount,
            'payment_type' => $payment->payment_type,
        ];
    }

}
