<?php

namespace App\Modules\Financial\Application;

use App\Models\Customer;
use App\Models\InterestCalculationItem;
use App\Models\LedgerEntry;
use App\Models\Sale;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Calculates an as-of customer balance without creating or changing financial records.
 */
class ReadOnlyCustomerBalancePreviewService
{
    public function __construct(
        private readonly CurrentShop $currentShop,
        private readonly BalanceProjectionService $projections,
        private readonly InterestCalculationKernel $kernel,
        private readonly InterestPolicyResolver $policies,
    ) {}

    /**
     * @return array{as_of_date:string,principal_outstanding:string,posted_late_fee_outstanding:string,unposted_late_fee_estimate:string,total_payable_estimate:string,sales_breakdown:array<int,array<string,mixed>>,is_read_only:bool}
     */
    public function preview(Customer $customer, DateTimeInterface $asOfDate): array
    {
        $shop = $this->currentShop->require();
        if ((int) $customer->shop_id !== (int) $shop->getKey() || $customer->getKey() === null) {
            throw new DomainException('The customer does not belong to the current Shop.');
        }

        $asOf = DateTimeImmutable::createFromInterface($asOfDate)->setTime(0, 0);
        $asOfString = $asOf->format('Y-m-d');
        $cutoffExclusive = $asOf->modify('+1 day')->format('Y-m-d');
        $balances = $this->projections->ledgerBalances($customer, $asOfString);
        $estimatedLateFee = BigDecimal::zero();
        $salesBreakdown = [];

        $sales = Sale::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->whereNotNull('posted_at')
            ->where('sale_date', '<', $cutoffExclusive)
            ->orderBy('sale_date')
            ->orderBy('id')
            ->get();

        foreach ($sales as $sale) {
            $saleBreakdown = $this->estimateSaleLateFee($customer, $sale, $cutoffExclusive);
            $estimatedLateFee = $estimatedLateFee->plus(BigDecimal::of($saleBreakdown['estimated_late_fee']));
            $salesBreakdown[] = $saleBreakdown;
        }

        $estimatedLateFee = $estimatedLateFee->toScale(2);
        $currentPayable = BigDecimal::of($balances['total_payable']);

        return [
            'as_of_date' => $asOfString,
            'principal_outstanding' => $balances['principal_balance'],
            'posted_late_fee_outstanding' => $balances['interest_balance'],
            'unposted_late_fee_estimate' => (string) $estimatedLateFee,
            'total_payable_estimate' => (string) $currentPayable->plus($estimatedLateFee)->toScale(2),
            'sales_breakdown' => $salesBreakdown,
            'is_read_only' => true,
        ];
    }

    /**
     * Builds a read-only, sale-by-sale explanation of the unposted estimate.
     *
     * @return array{sale_id:int,sale_date:string,sale_amount:string,remaining_principal:string,estimated_late_fee:string,intervals:array<int,array<string,mixed>>}
     */
    /**
     * Builds a read-only, sale-by-sale explanation of the unposted estimate.
     *
     * @return array{sale_id:int,sale_date:string,sale_amount:string,remaining_principal:string,posted_late_fee_outstanding:string,estimated_late_fee:string,intervals:array<int,array<string,mixed>>}
     */
    private function estimateSaleLateFee(Customer $customer, Sale $sale, string $cutoffExclusive): array
    {
        $lastCalculatedEnd = InterestCalculationItem::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->where('sale_id', $sale->getKey())
            ->max('interval_end_date_exclusive');

        $startDate = $lastCalculatedEnd === null
            ? $sale->sale_date->format('Y-m-d')
            : (string) $lastCalculatedEnd;

        $principalEntries = LedgerEntry::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->where('sale_id', $sale->getKey())
            ->where('component', 'PRINCIPAL')
            ->where('effective_date', '<', $cutoffExclusive)
            ->orderBy('effective_date')
            ->orderBy('sequence_number')
            ->get(['effective_date', 'debit_amount', 'credit_amount']);

        $principalDebits = '0.00';
        $principalCredits = '0.00';
        foreach ($principalEntries as $entry) {
            $principalDebits = (string) BigDecimal::of($principalDebits)->plus((string) $entry->debit_amount);
            $principalCredits = (string) BigDecimal::of($principalCredits)->plus((string) $entry->credit_amount);
        }
        $remainingPrincipal = BigDecimal::of($principalDebits)->minus($principalCredits)->toScale(2);

        $postedInterestDebits = (string) LedgerEntry::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->where('sale_id', $sale->getKey())
            ->where('component', 'INTEREST')
            ->where('effective_date', '<', $cutoffExclusive)
            ->sum('debit_amount');
        $postedInterestCredits = (string) LedgerEntry::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->where('sale_id', $sale->getKey())
            ->where('component', 'INTEREST')
            ->where('effective_date', '<', $cutoffExclusive)
            ->sum('credit_amount');
        $postedLateFeeOutstanding = BigDecimal::of($postedInterestDebits ?: '0.00')
            ->minus($postedInterestCredits ?: '0.00')
            ->toScale(2);

        $base = [
            'sale_id' => (int) $sale->getKey(),
            'sale_date' => $sale->sale_date->format('Y-m-d'),
            'sale_amount' => (string) BigDecimal::of((string) $sale->amount)->toScale(2),
            'remaining_principal' => (string) $remainingPrincipal,
            'posted_late_fee_outstanding' => (string) $postedLateFeeOutstanding,
        ];

        if ($startDate >= $cutoffExclusive) {
            return [...$base, 'estimated_late_fee' => '0.00', 'intervals' => []];
        }

        $boundaries = array_values(array_unique([
            $startDate,
            $cutoffExclusive,
            ...$this->policyBoundaries((int) $customer->shop_id, (int) $customer->getKey(), $startDate, $cutoffExclusive),
            ...$principalEntries
                ->pluck('effective_date')
                ->map(fn ($date): string => (string) $date)
                ->filter(fn (string $date): bool => $date > $startDate && $date < $cutoffExclusive)
                ->all(),
        ]));
        sort($boundaries, SORT_STRING);

        $projectedCapitalizedPrincipal = BigDecimal::zero();
        $totalEstimate = BigDecimal::zero();
        $intervals = [];

        for ($index = 0; $index < count($boundaries) - 1; $index++) {
            $intervalStart = $boundaries[$index];
            $intervalEnd = $boundaries[$index + 1];

            if ($intervalStart >= $intervalEnd) {
                continue;
            }

            $debits = '0.00';
            $credits = '0.00';
            foreach ($principalEntries as $entry) {
                if ($entry->effective_date->format('Y-m-d') > $intervalStart) {
                    break;
                }
                $debits = (string) BigDecimal::of($debits)->plus((string) $entry->debit_amount);
                $credits = (string) BigDecimal::of($credits)->plus((string) $entry->credit_amount);
            }

            $principalAtStart = BigDecimal::of($debits)->minus($credits)->plus($projectedCapitalizedPrincipal)->toScale(2);
            if ($principalAtStart->isNegative()) {
                throw new DomainException('A Sale has a negative principal ledger balance.');
            }

            $policy = $this->policies->resolve($customer, new DateTimeImmutable($intervalStart));
            $result = $this->kernel->calculate(
                $sale->sale_date,
                new DateTimeImmutable($intervalStart),
                new DateTimeImmutable($intervalEnd),
                (string) $principalAtStart,
                $policy['monthly_rate_percent'],
                $policy['grace_days'],
            );

            $intervalEstimate = BigDecimal::of($result['posted_interest']);
            $totalEstimate = $totalEstimate->plus($intervalEstimate);
            $intervals[] = [
                'period_start' => $intervalStart,
                'period_end_exclusive' => $intervalEnd,
                'chargeable_from' => $result['interval_start_date'],
                'chargeable_to' => $result['actual_days'] > 0
                    ? (new DateTimeImmutable($intervalEnd))->modify('-1 day')->format('Y-m-d')
                    : null,
                'actual_days' => $result['actual_days'],
                'grace_days' => $policy['grace_days'],
                'monthly_rate_percent' => $policy['monthly_rate_percent'],
                'principal_basis' => (string) $principalAtStart,
                'capitalization_enabled' => $policy['capitalization_enabled'],
                'estimated_late_fee' => (string) $intervalEstimate->toScale(2),
            ];

            if ($policy['capitalization_enabled']) {
                $projectedCapitalizedPrincipal = $projectedCapitalizedPrincipal->plus($intervalEstimate);
            }
        }

        return [...$base, 'estimated_late_fee' => (string) $totalEstimate->toScale(2), 'intervals' => $intervals];
    }

    /**
     * @return array<int, string>
     */
    private function policyBoundaries(int $shopId, int $customerId, string $startDate, string $cutoffExclusive): array
    {
        $shopPolicy = DB::table('interest_policies')
            ->where('shop_id', $shopId)
            ->where('policy_code', InterestPolicyResolver::DEFAULT_POLICY_CODE)
            ->first();

        if ($shopPolicy === null) {
            throw new DomainException('The shop default interest policy has not been configured.');
        }

        $shopVersions = DB::table('interest_policy_versions')
            ->where('shop_id', $shopId)
            ->where('interest_policy_id', $shopPolicy->id)
            ->get(['effective_from', 'effective_to']);

        $customerVersions = DB::table('customer_interest_policy_versions')
            ->where('shop_id', $shopId)
            ->where('customer_id', $customerId)
            ->get(['effective_from', 'effective_to']);

        $dates = [];
        foreach ($shopVersions->concat($customerVersions) as $version) {
            foreach ([$version->effective_from, $version->effective_to] as $date) {
                if ($date !== null && $date > $startDate && $date < $cutoffExclusive) {
                    $dates[] = (string) $date;
                }
            }
        }

        return $dates;
    }
}
