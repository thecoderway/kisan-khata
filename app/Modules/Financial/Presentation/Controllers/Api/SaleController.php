<?php

namespace App\Modules\Financial\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use App\Modules\Financial\Application\SalePostingService;
use App\Modules\Financial\Application\SaleRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        $filters = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'village_code' => ['nullable', 'string', 'max:20', 'exists:villages,villageCode'],
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['date_desc', 'date_asc', 'amount_desc', 'amount_asc'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'payment_status' => ['nullable', Rule::in([
                Sale::PAYMENT_STATUS_UNPAID,
                Sale::PAYMENT_STATUS_PARTIALLY_PAID,
                Sale::PAYMENT_STATUS_PAID,
            ])],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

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
            WHEN sales.sale_payment_choice = 'PAID' THEN COALESCE(auto.auto_collected, 0)
            ELSE COALESCE(principal.principal_collected, 0)
        END";

        $query = Sale::query()->with('customer:id,name_original,name_hi,name_en,status,deleted_at')
            ->leftJoinSub($principalCollections, 'principal', function ($join): void {
                $join->on('principal.sale_id', '=', 'sales.id')
                    ->on('principal.customer_id', '=', 'sales.customer_id')
                    ->on('principal.shop_id', '=', 'sales.shop_id');
            })
            ->leftJoinSub($saleDayCollections, 'auto', function ($join): void {
                $join->on('auto.source_sale_id', '=', 'sales.id')
                    ->on('auto.shop_id', '=', 'sales.shop_id');
            })
            ->select('sales.*')
            ->selectRaw("CAST(($collectedExpression) AS DECIMAL(20,2)) AS collected_amount")
            ->selectRaw("CAST((sales.amount - ($collectedExpression)) AS DECIMAL(20,2)) AS remaining_amount")
            ->whereNotNull('sales.posted_at')
            ->when(isset($filters['customer_id']), fn ($q) => $q->where('sales.customer_id', $filters['customer_id']))
            ->when(isset($filters['village_code']), fn ($q) => $q->whereHas('customer', fn ($customer) => $customer->where('village_code', $filters['village_code'])))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('sales.sale_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('sales.sale_date', '<=', $filters['to']))
            ->when(isset($filters['payment_status']), fn ($q) => $q->where('sales.payment_status', $filters['payment_status']))
            ->when(isset($filters['q']), function ($query) use ($filters): void {
                $term = '%'.trim($filters['q']).'%';
                $query->where(function ($nested) use ($term): void {
                    $nested->where('sales.sale_number', 'like', $term)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name_original', 'like', $term)
                            ->orWhere('name_hi', 'like', $term)->orWhere('name_en', 'like', $term)->orWhere('mobile', 'like', $term));
                });
            });

        match ($filters['sort'] ?? 'date_desc') {
            'date_asc' => $query->orderBy('sales.sale_date')->orderBy('sales.id'),
            'amount_desc' => $query->orderByDesc('sales.amount')->orderByDesc('sales.id'),
            'amount_asc' => $query->orderBy('sales.amount')->orderBy('sales.id'),
            default => $query->orderByDesc('sales.sale_date')->orderByDesc('sales.id'),
        };

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20));

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request, SalePostingService $posting): JsonResponse
    {
        Gate::authorize('create', Sale::class);

        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'payment_choice' => ['required', Rule::in([Sale::PAYMENT_CHOICE_PAID, Sale::PAYMENT_CHOICE_UNPAID])],
            'sale_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'regex:/^\\d{1,12}(?:\\.\\d{1,2})?$/'],
            'description' => ['nullable', 'string', 'max:5000'],
            'items_present' => ['sometimes', 'in:1'],
            'items' => ['sometimes', 'array', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\\d{0,14})(?:\\.\\d{1,3})?$/', 'numeric', 'gt:0'],
        ]);
        $key = trim((string) $request->header('Idempotency-Key'));

        abort_if($key === '' || mb_strlen($key) > 255, 422, 'A valid Idempotency-Key header is required.');

        $customer = Customer::query()->findOrFail($data['customer_id']);
        Gate::authorize('view', $customer);

        $sale = $posting->post(
            $request->user(),
            $customer,
            $data['payment_choice'],
            new \DateTimeImmutable($data['sale_date']),
            $data['amount'],
            $data['description'] ?? null,
            $key,
            $data['items'] ?? [],
        );

        return response()->json(['success' => true, 'message' => 'बिक्री सफलतापूर्वक पोस्ट हुई।', 'data' => $sale->fresh()], 201);
    }

    public function revise(Request $request, int $sale, SaleRevisionService $revisions): JsonResponse
    {
        $sale = Sale::query()->findOrFail($sale);
        Gate::authorize('revise', $sale);

        $reason = $request->input('reason');
        if (is_string($reason)) {
            $request->merge(['reason' => trim($reason)]);
        }

        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:5000'],
            'reason' => ['required', 'string', 'max:500'],
            'items_present' => ['sometimes', 'in:1'],
            'items' => ['sometimes', 'array', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\\d{0,14})(?:\\.\\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.lineage_key' => ['nullable', 'string', 'size:26', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/'],
        ]);
        $key = trim((string) $request->header('Idempotency-Key'));
        abort_if($key === '' || mb_strlen($key) > 255, 422, 'A valid Idempotency-Key header is required.');

        $revision = $revisions->reviseDescription(
            $request->user(),
            $sale,
            $data['description'] ?? null,
            $data['reason'],
            $key,
            array_key_exists('items_present', $data) ? ($data['items'] ?? []) : null,
        );

        return response()->json(['success' => true, 'message' => 'बिक्री विवरण संशोधित हो गया है।', 'data' => $revision->fresh()], 201);
    }

    public function show(int $sale): JsonResponse
    {
        $sale = Sale::query()->with([
            'customer:id,name_original,name_hi,name_en,status,deleted_at',
            'saleDayPayment',
            'allocationItems.payment',
            'ledgerEntries',
            'financialTransaction',
            'revisions.actor:id,name',
            'items',
            'customerReturns.items.dispositions',
        ])->findOrFail($sale);
        Gate::authorize('view', $sale);

        return response()->json(['data' => $sale]);
    }
}
