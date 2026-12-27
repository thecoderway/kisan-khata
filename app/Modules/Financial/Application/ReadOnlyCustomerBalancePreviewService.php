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
     * @return array{as_of_date:string,principal_outstanding:string,posted_late_fee_outstanding:string,unposted_late_fee_estimate:string,total_payable_estimate:string,is_read_only:bool}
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

        $sales = Sale::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->whereNotNull('posted_at')
            ->where('sale_date', '<', $cutoffExclusive)
            ->orderBy('sale_date')
            ->orderBy('id')
            ->get();

        foreach ($sales as $sale) {
            $estimatedLateFee = $estimatedLateFee->plus(
                $this->estimateSaleLateFee($customer, $sale, $cutoffExclusive),
            );
        }

        $estimatedLateFee = $estimatedLateFee->toScale(2);
        $currentPayable = BigDecimal::of($balances['total_payable']);

        return [
            'as_of_date' => $asOfString,
            'principal_outstanding' => $balances['principal_balance'],
            'posted_late_fee_outstanding' => $balances['interest_balance'],
            'unposted_late_fee_estimate' => (string) $estimatedLateFee,
            'total_payable_estimate' => (string) $currentPayable->plus($estimatedLateFee)->toScale(2),
            'is_read_only' => true,
        ];
    }

    private function estimateSaleLateFee(Customer $customer, Sale $sale, string $cutoffExclusive): BigDecimal
    {
        $lastCalculatedEnd = InterestCalculationItem::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->where('sale_id', $sale->getKey())
            ->max('interval_end_date_exclusive');

        $startDate = $lastCalculatedEnd === null
            ? $sale->sale_date->format('Y-m-d')
            : (string) $lastCalculatedEnd;

        if ($startDate >= $cutoffExclusive) {
            return BigDecimal::zero();
        }

        $principalEntries = LedgerEntry::query()
            ->where('shop_id', $customer->shop_id)
            ->where('customer_id', $customer->getKey())
            ->where('sale_id', $sale->getKey())
            ->where('component', 'PRINCIPAL')
            ->where('effective_date', '<', $cutoffExclusive)
            ->orderBy('effective_date')
            ->orderBy('sequence_number')
            ->get(['effective_date', 'debit_amount', 'credit_amount']);

        $boundaries = array_values(array_unique([
            $startDate,
            $cutoffExclusive,
            ...$this->policyBoundaries((int) $customer->shop_id, (int) $customer->getKey(), $startDate, $cutoffExclusive),
            ...$principalEntries
                ->pluck('effective_date')
                ->map(fn ($date): string => $date->format('Y-m-d'))
                ->filter(fn (string $date): bool => $date > $startDate && $date < $cutoffExclusive)
                ->all(),
        ]));
        sort($boundaries, SORT_STRING);

        $principalAtStart = BigDecimal::zero();
        $projectedCapitalizedPrincipal = BigDecimal::zero();
        $totalEstimate = BigDecimal::zero();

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

            if ($policy['capitalization_enabled']) {
                $projectedCapitalizedPrincipal = $projectedCapitalizedPrincipal->plus($intervalEstimate);
            }
        }

        return $totalEstimate->toScale(2);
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
