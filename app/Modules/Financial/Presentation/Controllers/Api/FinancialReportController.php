<?php

namespace App\Modules\Financial\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FinancialReportController extends Controller
{
    public function outstanding(Request $request, CurrentShop $currentShop): JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);

        $filters = $request->validate([
            'as_of' => ['required', 'date_format:Y-m-d'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'village_code' => ['nullable', 'string', 'max:20', 'exists:villages,villageCode'],
            'positive_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $shopId = $currentShop->require()->getKey();
        $history = DB::table('ledger_entries')->select('customer_id')->where('shop_id', $shopId)->groupBy('customer_id');
        $lastInterestCalculations = DB::table('interest_calculation_runs')
            ->select('customer_id')
            ->selectRaw('MAX(cutoff_date_exclusive) AS last_interest_calculation_date')
            ->where('shop_id', $shopId)
            ->where('status', 'COMPLETED')
            ->whereDate('cutoff_date_exclusive', '<=', $filters['as_of'])
            ->groupBy('customer_id');

        $ledger = DB::table('ledger_entries')
            ->select('customer_id')
            ->selectRaw("SUM(CASE WHEN component = 'PRINCIPAL' THEN debit_amount - credit_amount ELSE 0 END) AS principal_balance")
            ->selectRaw("SUM(CASE WHEN component = 'INTEREST' THEN debit_amount - credit_amount ELSE 0 END) AS interest_balance")
            ->where('shop_id', $shopId)
            ->whereDate('effective_date', '<=', $filters['as_of'])
            ->groupBy('customer_id');

        $query = DB::table('customers as c')
            ->joinSub($history, 'history', fn ($join) => $join->on('history.customer_id', '=', 'c.id'))
            ->leftJoinSub($ledger, 'balances', fn ($join) => $join->on('balances.customer_id', '=', 'c.id'))
            ->leftJoinSub($lastInterestCalculations, 'last_interest_calculation', fn ($join) => $join->on('last_interest_calculation.customer_id', '=', 'c.id'))
            ->where('c.shop_id', $shopId)
            ->select([
                'c.id as customer_id', 'c.name_original', 'c.name_hi', 'c.name_en',
                'c.mobile', 'c.status', 'c.deleted_at',
                'last_interest_calculation.last_interest_calculation_date',
            ])
            ->selectRaw('CAST(COALESCE(balances.principal_balance, 0) AS DECIMAL(20,2)) AS principal')
            ->selectRaw('CAST(COALESCE(balances.interest_balance, 0) AS DECIMAL(20,2)) AS interest')
            ->selectRaw('CAST(COALESCE(balances.principal_balance, 0) + COALESCE(balances.interest_balance, 0) AS DECIMAL(20,2)) AS total')
            ->when(isset($filters['customer_id']), fn (Builder $builder) => $builder->where('c.id', $filters['customer_id']))
            ->when(isset($filters['village_code']), fn (Builder $builder) => $builder->where('c.village_code', $filters['village_code']))
            ->when(filter_var($filters['positive_only'] ?? false, FILTER_VALIDATE_BOOLEAN), fn (Builder $builder) => $builder->whereRaw('(COALESCE(balances.principal_balance, 0) + COALESCE(balances.interest_balance, 0)) > 0'))
            ->orderBy('c.name_original')->orderBy('c.id');

        $summary = (clone $query)->reorder()->select([])->selectRaw('COUNT(*) AS customer_count')
            ->selectRaw('COALESCE(SUM(COALESCE(balances.principal_balance, 0)), 0) AS principal_total')
            ->selectRaw('COALESCE(SUM(COALESCE(balances.interest_balance, 0)), 0) AS interest_total')
            ->selectRaw('COALESCE(SUM(COALESCE(balances.principal_balance, 0) + COALESCE(balances.interest_balance, 0)), 0) AS grand_total')
            ->first();

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20));

        return $this->reportResponse($paginator, [
            'customer_count' => (int) $summary->customer_count,
            'principal_total' => $this->decimal($summary->principal_total),
            'interest_total' => $this->decimal($summary->interest_total),
            'grand_total' => $this->decimal($summary->grand_total),
        ], $filters);
    }

    public function sales(Request $request, CurrentShop $currentShop): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'village_code' => ['nullable', 'string', 'max:20', 'exists:villages,villageCode'],
            'payment_status' => ['nullable', Rule::in([
                Sale::PAYMENT_STATUS_UNPAID, Sale::PAYMENT_STATUS_PARTIALLY_PAID, Sale::PAYMENT_STATUS_PAID,
            ])],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['date_desc', 'date_asc', 'amount_desc', 'amount_asc'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $shopId = $currentShop->require()->getKey();
        $principalCollections = DB::table('payment_allocation_items as pai')
            ->join('payments as p', 'p.id', '=', 'pai.payment_id')
            ->where('pai.component_type', 'PRINCIPAL')
            ->whereNotNull('p.posted_at')
            ->select('pai.sale_id', 'pai.customer_id', 'p.shop_id')
            ->selectRaw('SUM(CASE WHEN pai.reverses_allocation_item_id IS NULL THEN pai.amount ELSE -pai.amount END) AS principal_collected')
            ->groupBy('pai.sale_id', 'pai.customer_id', 'p.shop_id');
        $saleDayCollections = DB::table('payments as p')
            ->where('p.payment_type', Payment::TYPE_SALE_DAY_AUTO)
            ->whereNotNull('p.source_sale_id')
            ->whereNotNull('p.posted_at')
            ->select('p.source_sale_id', 'p.shop_id')
            ->selectRaw('SUM(p.amount) AS auto_collected')
            ->groupBy('p.source_sale_id', 'p.shop_id');

        $collectedExpression = "CASE
            WHEN s.sale_payment_choice = 'PAID' THEN COALESCE(auto.auto_collected, 0)
            ELSE COALESCE(principal.principal_collected, 0)
        END";

        $query = DB::table('sales as s')
            ->join('customers as c', function ($join): void {
                $join->on('c.id', '=', 's.customer_id')->on('c.shop_id', '=', 's.shop_id');
            })
            ->leftJoinSub($principalCollections, 'principal', function ($join): void {
                $join->on('principal.sale_id', '=', 's.id')
                    ->on('principal.customer_id', '=', 's.customer_id')
                    ->on('principal.shop_id', '=', 's.shop_id');
            })
            ->leftJoinSub($saleDayCollections, 'auto', function ($join): void {
                $join->on('auto.source_sale_id', '=', 's.id')
                    ->on('auto.shop_id', '=', 's.shop_id');
            })
            ->where('s.shop_id', $shopId)
            ->whereNotNull('s.posted_at')
            ->select([
                's.id', 's.sale_number', 's.sale_date', 's.description', 's.amount',
                's.payment_status', 's.posted_at', 'c.id as customer_id',
                'c.name_original as customer_name', 'c.name_hi as customer_name_hi',
                'c.name_en as customer_name_en', 'c.mobile as customer_mobile', 'c.deleted_at as customer_deleted_at',
            ])
            ->selectRaw("CAST(($collectedExpression) AS DECIMAL(20,2)) AS collected_amount")
            ->selectRaw("CAST((s.amount - ($collectedExpression)) AS DECIMAL(20,2)) AS remaining_amount")
            ->when(isset($filters['from']), fn (Builder $builder) => $builder->whereDate('s.sale_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $builder) => $builder->whereDate('s.sale_date', '<=', $filters['to']))
            ->when(isset($filters['customer_id']), fn (Builder $builder) => $builder->where('s.customer_id', $filters['customer_id']))
            ->when(isset($filters['village_code']), fn (Builder $builder) => $builder->where('c.village_code', $filters['village_code']))
            ->when(isset($filters['payment_status']), fn (Builder $builder) => $builder->where('s.payment_status', $filters['payment_status']))
            ->when(isset($filters['q']), function (Builder $builder) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $builder->where(function (Builder $nested) use ($term): void {
                    $nested->where('s.sale_number', 'like', $term)
                        ->orWhere('c.name_original', 'like', $term)
                        ->orWhere('c.name_hi', 'like', $term)
                        ->orWhere('c.name_en', 'like', $term)
                        ->orWhere('c.mobile', 'like', $term);
                });
            });

        $summary = (clone $query)->reorder()->select([])->selectRaw('COUNT(*) AS sale_count')
            ->selectRaw('COALESCE(SUM(s.amount), 0) AS gross_sales')
            ->selectRaw("COALESCE(SUM($collectedExpression), 0) AS collected_amount")
            ->selectRaw("COALESCE(SUM(s.amount - ($collectedExpression)), 0) AS remaining_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN s.payment_status = 'PAID' THEN s.amount ELSE 0 END), 0) AS paid_sales_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN s.payment_status = 'PARTIALLY_PAID' THEN s.amount ELSE 0 END), 0) AS partially_paid_sales_amount")
            ->selectRaw("COALESCE(SUM(CASE WHEN s.payment_status = 'UNPAID' THEN s.amount ELSE 0 END), 0) AS unpaid_sales_amount")
            ->first();
        match ($filters['sort'] ?? 'date_desc') {
            'date_asc' => $query->orderBy('s.sale_date')->orderBy('s.id'),
            'amount_desc' => $query->orderByDesc('s.amount')->orderByDesc('s.id'),
            'amount_asc' => $query->orderBy('s.amount')->orderBy('s.id'),
            default => $query->orderByDesc('s.sale_date')->orderByDesc('s.id'),
        };
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20));

        return $this->reportResponse($paginator, [
            'sale_count' => (int) $summary->sale_count,
            'gross_sales' => $this->decimal($summary->gross_sales),
            'collected_amount' => $this->decimal($summary->collected_amount),
            'remaining_amount' => $this->decimal($summary->remaining_amount),
            'paid_sales_amount' => $this->decimal($summary->paid_sales_amount),
            'partially_paid_sales_amount' => $this->decimal($summary->partially_paid_sales_amount),
            'unpaid_sales_amount' => $this->decimal($summary->unpaid_sales_amount),
        ], $filters);
    }

    public function payments(Request $request, CurrentShop $currentShop): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'village_code' => ['nullable', 'string', 'max:20', 'exists:villages,villageCode'],
            'payment_method' => ['nullable', 'string', 'max:32'],
            'payment_type' => ['nullable', Rule::in([Payment::TYPE_NORMAL, Payment::TYPE_SALE_DAY_AUTO, Payment::TYPE_REVERSAL])],
            'sort' => ['nullable', Rule::in(['date_desc', 'date_asc', 'amount_desc', 'amount_asc'])],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $shopId = $currentShop->require()->getKey();
        $query = DB::table('payments as p')
            ->join('customers as c', function ($join): void {
                $join->on('c.id', '=', 'p.customer_id')->on('c.shop_id', '=', 'p.shop_id');
            })
            ->leftJoin('payments as original', function ($join): void {
                $join->on('original.id', '=', 'p.reversal_of_payment_id')->on('original.shop_id', '=', 'p.shop_id');
            })
            ->leftJoin('payments as replacement_for', function ($join): void {
                $join->on('replacement_for.id', '=', 'p.replacement_for_payment_id')->on('replacement_for.shop_id', '=', 'p.shop_id');
            })
            ->leftJoin('payments as reversal', function ($join): void {
                $join->on('reversal.reversal_of_payment_id', '=', 'p.id')
                    ->on('reversal.shop_id', '=', 'p.shop_id')
                    ->whereNotNull('reversal.posted_at');
            })
            ->where('p.shop_id', $shopId)
            ->whereNotNull('p.posted_at')
            ->where('p.payment_type', '!=', Payment::TYPE_REVERSAL)
            ->select([
                'p.id', 'p.payment_number', 'p.payment_date', 'p.payment_type',
                'p.payment_method', 'p.reference_number', 'p.description', 'p.amount',
                'p.reversal_of_payment_id', 'p.replacement_for_payment_id',
                'original.payment_number as reversed_payment_number',
                'replacement_for.payment_number as replacement_for_payment_number',
                'reversal.payment_number as reversal_payment_number',
                'reversal.payment_date as reversal_payment_date',
                'reversal.amount as reversal_amount',
                'reversal.description as reversal_description',
                'c.id as customer_id', 'c.name_original as customer_name',
                'c.name_hi as customer_name_hi', 'c.name_en as customer_name_en',
                'c.mobile as customer_mobile', 'c.deleted_at as customer_deleted_at',
            ])
            ->when(isset($filters['from']), fn (Builder $builder) => $builder->whereDate('p.payment_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $builder) => $builder->whereDate('p.payment_date', '<=', $filters['to']))
            ->when(isset($filters['customer_id']), fn (Builder $builder) => $builder->where('p.customer_id', $filters['customer_id']))
            ->when(isset($filters['village_code']), fn (Builder $builder) => $builder->where('c.village_code', $filters['village_code']))
            ->when(isset($filters['payment_method']), fn (Builder $builder) => $builder->where('p.payment_method', $filters['payment_method']))
            ->when(isset($filters['payment_type']), function (Builder $builder) use ($filters): void {
                if ($filters['payment_type'] === Payment::TYPE_REVERSAL) {
                    $builder->whereNotNull('reversal.id');
                } else {
                    $builder->where('p.payment_type', $filters['payment_type']);
                }
            })
            ->when(isset($filters['q']), function (Builder $builder) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $builder->where(function (Builder $nested) use ($term): void {
                    $nested->where('p.payment_number', 'like', $term)
                        ->orWhere('p.reference_number', 'like', $term)
                        ->orWhere('reversal.payment_number', 'like', $term)
                        ->orWhere('c.name_original', 'like', $term)
                        ->orWhere('c.name_hi', 'like', $term)
                        ->orWhere('c.name_en', 'like', $term)
                        ->orWhere('c.mobile', 'like', $term);
                });
            });

        $totals = DB::table('payments as p')->join('customers as c', function ($join): void {
            $join->on('c.id', '=', 'p.customer_id')->on('c.shop_id', '=', 'p.shop_id');
        })->where('p.shop_id', $shopId)->whereNotNull('p.posted_at')
            ->when(isset($filters['from']), fn (Builder $builder) => $builder->whereDate('p.payment_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $builder) => $builder->whereDate('p.payment_date', '<=', $filters['to']))
            ->when(isset($filters['customer_id']), fn (Builder $builder) => $builder->where('p.customer_id', $filters['customer_id']))
            ->when(isset($filters['village_code']), fn (Builder $builder) => $builder->where('c.village_code', $filters['village_code']))
            ->when(isset($filters['payment_method']), fn (Builder $builder) => $builder->where('p.payment_method', $filters['payment_method']))
            ->when(isset($filters['payment_type']), fn (Builder $builder) => $builder->where('p.payment_type', $filters['payment_type']))
            ->when(isset($filters['q']), function (Builder $builder) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $builder->whereExists(function (Builder $sub) use ($term): void {
                    $sub->selectRaw('1')->from('customers as c')->whereColumn('c.id', 'p.customer_id')
                        ->whereColumn('c.shop_id', 'p.shop_id')
                        ->where(function (Builder $nested) use ($term): void {
                            $nested->where('p.payment_number', 'like', $term)
                                ->orWhere('p.reference_number', 'like', $term)
                                ->orWhere('c.name_original', 'like', $term)
                                ->orWhere('c.name_hi', 'like', $term)
                                ->orWhere('c.name_en', 'like', $term)
                                ->orWhere('c.mobile', 'like', $term);
                        });
                });
            });

        $summaryRows = (clone $totals)->selectRaw("
            COALESCE(SUM(CASE WHEN p.payment_type = 'NORMAL' AND p.replacement_for_payment_id IS NULL THEN p.amount ELSE 0 END), 0) AS normal_receipts,
            COALESCE(SUM(CASE WHEN p.payment_type = 'NORMAL' AND p.replacement_for_payment_id IS NOT NULL THEN p.amount ELSE 0 END), 0) AS unverified_replacements,
            COUNT(CASE WHEN p.payment_type = 'NORMAL' AND p.replacement_for_payment_id IS NOT NULL THEN 1 END) AS replacement_count,
            COALESCE(SUM(CASE
                WHEN p.payment_type = 'REVERSAL'
                    AND EXISTS (
                        SELECT 1
                        FROM payments AS reversed_original
                        WHERE reversed_original.id = p.reversal_of_payment_id
                            AND reversed_original.shop_id = p.shop_id
                            AND reversed_original.payment_type = 'NORMAL'
                            AND reversed_original.replacement_for_payment_id IS NULL
                    )
                THEN p.amount ELSE 0 END), 0) AS reversals,
            COUNT(CASE
                WHEN p.payment_type = 'REVERSAL'
                    AND EXISTS (
                        SELECT 1
                        FROM payments AS reversed_original
                        WHERE reversed_original.id = p.reversal_of_payment_id
                            AND reversed_original.shop_id = p.shop_id
                            AND reversed_original.payment_type = 'NORMAL'
                            AND reversed_original.replacement_for_payment_id IS NULL
                    )
                THEN 1 END) AS reversal_count,
            COALESCE(SUM(CASE WHEN p.payment_type = 'SALE_DAY_AUTO' THEN p.amount ELSE 0 END), 0) AS auto_settlements
        ")->first();

        match ($filters['sort'] ?? 'date_desc') {
            'date_asc' => $query->orderBy('p.payment_date')->orderBy('p.id'),
            'amount_desc' => $query->orderByDesc('p.amount')->orderByDesc('p.id'),
            'amount_asc' => $query->orderBy('p.amount')->orderBy('p.id'),
            default => $query->orderByDesc('p.payment_date')->orderByDesc('p.id'),
        };
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20));
        $normal = BigDecimal::of((string) $summaryRows->normal_receipts);
        $replacements = BigDecimal::of((string) $summaryRows->unverified_replacements);
        $reversals = BigDecimal::of((string) $summaryRows->reversals);
        $grossReceipts = $normal->plus($replacements)->toScale(2, RoundingMode::HalfUp);
        $netCollection = $grossReceipts->minus($reversals)->toScale(2, RoundingMode::HalfUp)->__toString();

        return $this->reportResponse($paginator, [
            'gross_receipts' => $this->decimal($grossReceipts->__toString()),
            'reversals' => $this->decimal($summaryRows->reversals),
            'reversal_count' => (int) $summaryRows->reversal_count,
            'net_collection' => $this->decimal($netCollection),
            'normal_receipts' => $this->decimal($summaryRows->normal_receipts),
            'unverified_replacements' => $this->decimal($summaryRows->unverified_replacements),
            'replacement_count' => (int) $summaryRows->replacement_count,
            'auto_settlements' => $this->decimal($summaryRows->auto_settlements),
        ], $filters);
    }

    public function interest(Request $request, CurrentShop $currentShop): JsonResponse
    {
        abort_unless((bool) $request->user()?->is_active && $request->user()?->role === User::ROLE_OWNER, 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'village_code' => ['nullable', 'string', 'max:20', 'exists:villages,villageCode'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = DB::table('interest_calculation_items as i')
            ->join('interest_calculation_runs as r', function ($join): void {
                $join->on('r.id', '=', 'i.calculation_run_id')->on('r.shop_id', '=', 'i.shop_id')
                    ->on('r.customer_id', '=', 'i.customer_id');
            })
            ->join('customers as c', function ($join): void {
                $join->on('c.id', '=', 'i.customer_id')->on('c.shop_id', '=', 'i.shop_id');
            })
            ->leftJoin('payments as trigger_payment', function ($join): void {
                $join->on('trigger_payment.id', '=', 'r.trigger_payment_id')
                    ->on('trigger_payment.shop_id', '=', 'r.shop_id')
                    ->on('trigger_payment.customer_id', '=', 'r.customer_id');
            })
            ->leftJoin('ledger_entries as le', function ($join): void {
                $join->on('le.id', '=', 'i.ledger_entry_id')->on('le.shop_id', '=', 'i.shop_id')
                    ->on('le.customer_id', '=', 'i.customer_id')
                    ->whereColumn('le.sale_id', 'i.sale_id')
                    ->whereColumn('le.effective_date', 'i.interval_end_date_exclusive')
                    ->where('le.debit_amount', '=', DB::raw('i.posted_interest'))
                    ->where('le.credit_amount', '=', '0')
                    ->where(function ($entry): void {
                        $entry->where(function ($interest): void {
                            $interest->where('le.entry_kind', 'INTEREST')
                                ->where('le.component', 'INTEREST');
                        })->orWhere(function ($capitalization): void {
                            $capitalization->where('le.entry_kind', 'CAPITALIZATION')
                                ->where('le.component', 'PRINCIPAL');
                        });
                    });
            })
            ->leftJoin('sales as s', function ($join): void {
                $join->on('s.id', '=', 'i.sale_id')->on('s.shop_id', '=', 'i.shop_id')
                    ->on('s.customer_id', '=', 'i.customer_id');
            })
            ->where('i.shop_id', $currentShop->require()->getKey())
            ->where('r.status', 'COMPLETED')
            ->select([
                'i.id', 'i.customer_id', 'c.name_original as customer_name',
                'c.name_hi as customer_name_hi', 'c.name_en as customer_name_en',
                's.sale_number', 's.sale_date', 'r.trigger_type', 'r.status as run_status',
                'trigger_payment.payment_date as trigger_payment_date',
                'r.cutoff_date_exclusive', 'i.interval_start_date',
                'i.interval_end_date_exclusive', 'i.actual_days', 'i.grace_days_applied',
                'i.monthly_rate_percent', 'i.eligible_principal_basis',
                'i.unrounded_interest', 'i.posted_interest', 'i.capitalization_enabled',
                'i.shop_policy_version_id', 'i.customer_policy_version_id',
                'i.ledger_entry_id', 'le.effective_date as posted_date',
            ])
            ->when(isset($filters['from']), fn (Builder $builder) => $builder->whereDate('le.effective_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $builder) => $builder->whereDate('le.effective_date', '<=', $filters['to']))
            ->when(isset($filters['customer_id']), fn (Builder $builder) => $builder->where('i.customer_id', $filters['customer_id']))
            ->when(isset($filters['village_code']), fn (Builder $builder) => $builder->where('c.village_code', $filters['village_code']))
            ->when(isset($filters['q']), function (Builder $builder) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $builder->where('s.sale_number', 'like', $term);
            })
            ->orderBy('le.effective_date')->orderBy('i.id');

        $summaryQuery = (clone $query)->reorder()->select([]);
        $summary = $summaryQuery->selectRaw('COUNT(*) AS item_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN le.id IS NOT NULL THEN i.posted_interest ELSE 0 END), 0) AS posted_interest_total')
            ->first();

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20));

        return $this->reportResponse($paginator, [
            'item_count' => (int) $summary->item_count,
            'posted_interest_total' => $this->decimal($summary->posted_interest_total),
        ], $filters);
    }

    private function reportResponse($paginator, array $summary, array $filters): JsonResponse
    {
        return response()->json([
            'data' => $paginator->items(),
            'summary' => $summary,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'filters' => $filters,
        ]);
    }

    private function decimal(mixed $value): string
    {
        return BigDecimal::of((string) ($value ?? '0'))->toScale(2, RoundingMode::HalfUp)->__toString();
    }
}
