<?php

namespace App\Modules\Financial\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Sale;
use App\Tenancy\CurrentShop;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FinancialRegisterController extends Controller
{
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

    public function cashMovements(Request $request, CurrentShop $currentShop): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'village_code' => ['nullable', 'string', 'max:20', 'exists:villages,villageCode'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['date_desc', 'date_asc', 'amount_desc', 'amount_asc'])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $shopId = $currentShop->require()->getKey();

        $cashReceipts = DB::table('payments as p')
            ->join('customers as c', function ($join): void {
                $join->on('c.id', '=', 'p.customer_id')->on('c.shop_id', '=', 'p.shop_id');
            })
            ->leftJoin('sales as s', function ($join): void {
                $join->on('s.id', '=', 'p.source_sale_id')->on('s.shop_id', '=', 'p.shop_id');
            })
            ->where('p.shop_id', $shopId)
            ->whereNotNull('p.posted_at')
            ->where(function (Builder $builder): void {
                $builder->where(function (Builder $normal): void {
                    $normal->where('p.payment_type', Payment::TYPE_NORMAL)->where('p.payment_method', 'CASH');
                })->orWhere('p.payment_type', Payment::TYPE_SALE_DAY_AUTO);
            })
            ->selectRaw('p.id AS id, p.payment_date AS movement_date, \'CASH_IN\' AS direction, p.amount AS amount')
            ->selectRaw('p.payment_number AS reference_number, s.sale_number AS sale_number')
            ->addSelect([
                'c.id as customer_id', 'c.name_original as customer_name',
                'c.name_hi as customer_name_hi', 'c.name_en as customer_name_en',
                'c.village_code', 'p.description',
            ])
            ->selectRaw('\'PAYMENT\' AS source_type');

        $cashReversals = DB::table('payments as p')
            ->join('customers as c', function ($join): void {
                $join->on('c.id', '=', 'p.customer_id')->on('c.shop_id', '=', 'p.shop_id');
            })
            ->leftJoin('payments as original', function ($join): void {
                $join->on('original.id', '=', 'p.reversal_of_payment_id')->on('original.shop_id', '=', 'p.shop_id');
            })
            ->leftJoin('sales as s', function ($join): void {
                $join->on('s.id', '=', 'original.source_sale_id')->on('s.shop_id', '=', 'p.shop_id');
            })
            ->where('p.shop_id', $shopId)
            ->whereNotNull('p.posted_at')
            ->where('p.payment_type', Payment::TYPE_REVERSAL)
            ->where('p.payment_method', 'CASH')
            ->selectRaw('p.id AS id, p.payment_date AS movement_date, \'CASH_OUT\' AS direction, p.amount AS amount')
            ->selectRaw("p.payment_number AS reference_number, s.sale_number AS sale_number")
            ->addSelect([
                'c.id as customer_id', 'c.name_original as customer_name',
                'c.name_hi as customer_name_hi', 'c.name_en as customer_name_en',
                'c.village_code', 'p.description',
            ])
            ->selectRaw('\'PAYMENT_REVERSAL\' AS source_type');

        $cashRefunds = DB::table('customer_return_settlements as crs')
            ->join('customer_returns as cr', function ($join): void {
                $join->on('cr.id', '=', 'crs.customer_return_id')
                    ->on('cr.shop_id', '=', 'crs.shop_id')
                    ->on('cr.customer_id', '=', 'crs.customer_id');
            })
            ->join('customers as c', function ($join): void {
                $join->on('c.id', '=', 'cr.customer_id')->on('c.shop_id', '=', 'cr.shop_id');
            })
            ->join('sales as s', function ($join): void {
                $join->on('s.id', '=', 'cr.sale_id')->on('s.shop_id', '=', 'cr.shop_id')
                    ->on('s.customer_id', '=', 'cr.customer_id');
            })
            ->where('crs.shop_id', $shopId)
            ->where('crs.settlement_type', 'CASH_REFUND')
            ->where('cr.status', 'POSTED')
            ->whereNotNull('cr.posted_at')
            ->selectRaw('cr.id AS id, cr.return_date AS movement_date, \'CASH_OUT\' AS direction, crs.amount AS amount')
            ->selectRaw('cr.return_number AS reference_number, s.sale_number AS sale_number')
            ->addSelect([
                'c.id as customer_id', 'c.name_original as customer_name',
                'c.name_hi as customer_name_hi', 'c.name_en as customer_name_en',
                'c.village_code', 'cr.reason as description',
            ])
            ->selectRaw('\'CUSTOMER_RETURN\' AS source_type');

        $movements = $cashReceipts->unionAll($cashReversals)->unionAll($cashRefunds);
        $query = DB::query()->fromSub($movements, 'cash_movements')
            ->when(isset($filters['from']), fn (Builder $builder) => $builder->whereDate('movement_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $builder) => $builder->whereDate('movement_date', '<=', $filters['to']))
            ->when(isset($filters['village_code']), fn (Builder $builder) => $builder->where('village_code', $filters['village_code']))
            ->when(isset($filters['q']), function (Builder $builder) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $builder->where(function (Builder $nested) use ($term): void {
                    $nested->where('reference_number', 'like', $term)
                        ->orWhere('sale_number', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhere('customer_name_hi', 'like', $term)
                        ->orWhere('customer_name_en', 'like', $term);
                });
            });

        $summary = (clone $query)->select([])->selectRaw('
            COUNT(*) AS movement_count,
            COALESCE(SUM(CASE WHEN direction = \'CASH_IN\' THEN amount ELSE 0 END), 0) AS cash_in,
            COALESCE(SUM(CASE WHEN direction = \'CASH_OUT\' THEN amount ELSE 0 END), 0) AS cash_out
        ')->first();

        match ($filters['sort'] ?? 'date_desc') {
            'date_asc' => $query->orderBy('movement_date')->orderBy('id'),
            'amount_desc' => $query->orderByDesc('amount')->orderByDesc('id'),
            'amount_asc' => $query->orderBy('amount')->orderBy('id'),
            default => $query->orderByDesc('movement_date')->orderByDesc('id'),
        };
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20));

        $cashIn = BigDecimal::of((string) $summary->cash_in);
        $cashOut = BigDecimal::of((string) $summary->cash_out);

        return $this->reportResponse($paginator, [
            'movement_count' => (int) $summary->movement_count,
            'cash_in' => $this->decimal($cashIn->__toString()),
            'cash_out' => $this->decimal($cashOut->__toString()),
            'net_cash_movement' => $this->decimal($cashIn->minus($cashOut)->toScale(2, RoundingMode::HalfUp)->__toString()),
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
