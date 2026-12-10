<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerReturn;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Inventory\Application\CustomerReturnEligibilityService;
use App\Modules\Inventory\Application\CustomerReturnPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CustomerReturnController extends Controller
{
    public function store(
        Request $request,
        int $sale,
        CustomerReturnPostingService $posting,
    ): JsonResponse {
        $sale = Sale::query()->findOrFail($sale);
        Gate::authorize('view', $sale);

        $actor = $request->user();
        if (!in_array($actor->role, [User::ROLE_OWNER, User::ROLE_MANAGER], true)) {
            throw new AccessDeniedHttpException('केवल Owner और Manager ग्राहक वापसी दर्ज कर सकते हैं।');
        }

        $idempotencyKey = (string) $request->header('Idempotency-Key', '');
        if ($idempotencyKey === '' || mb_strlen($idempotencyKey) > 255) {
            return response()->json([
                'message' => 'Idempotency-Key header अनिवार्य है।',
            ], 422);
        }

        $payload = $request->validate([
            'return_date' => ['required', 'date_format:Y-m-d'],
            'return_amount' => ['required', 'regex:/^\\d{1,13}(?:\\.\\d{1,2})?$/'],
            'cash_refund_amount' => ['required', 'regex:/^\\d{1,13}(?:\\.\\d{1,2})?$/'],
            'credit_adjustment_amount' => ['required', 'regex:/^\\d{1,13}(?:\\.\\d{1,2})?$/'],
            'reason' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sale_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\\d{0,14})(?:\\.\\d{1,3})?$/', 'numeric', 'gt:0'],
            'items.*.dispositions' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.dispositions.*.batch_id' => ['required', 'integer', 'min:1'],
            'items.*.dispositions.*.disposition' => ['required', Rule::in(['SALEABLE', 'DAMAGED', 'EXPIRED'])],
            'items.*.dispositions.*.quantity' => ['required', 'regex:/^(?:0|[1-9]\\d{0,14})(?:\\.\\d{1,3})?$/', 'numeric', 'gt:0'],
        ]);

        $return = $posting->post($actor, $sale, $payload, $idempotencyKey);

        return response()->json([
            'data' => [
                'id' => $return->getKey(),
                'return_number' => $return->return_number,
                'sale_id' => $return->sale_id,
                'return_date' => $return->return_date->toDateString(),
                'return_amount' => $return->return_amount,
                'cash_refund_amount' => $return->cash_refund_amount,
                'credit_adjustment_amount' => $return->credit_adjustment_amount,
                'status' => $return->status,
            ],
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        $filters = $request->validate([
            'sale_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $returns = CustomerReturn::query()
            ->with([
                'sale:id,sale_number,sale_date,amount',
                'customer:id,name_original,name_hi,name_en',
                'items:id,customer_return_id,product_name,unit_name,quantity,unit_price',
            ])
            ->when(isset($filters['sale_id']), fn ($query) => $query->where('sale_id', $filters['sale_id']))
            ->when(isset($filters['customer_id']), fn ($query) => $query->where('customer_id', $filters['customer_id']))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('return_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('return_date', '<=', $filters['to']))
            ->orderByDesc('return_date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20));

        return response()->json([
            'data' => $returns->getCollection()->map(fn ($return): array => [
                'id' => (int) $return->getKey(),
                'return_number' => $return->return_number,
                'return_date' => $return->return_date->toDateString(),
                'return_amount' => (string) $return->return_amount,
                'cash_refund_amount' => (string) $return->cash_refund_amount,
                'credit_adjustment_amount' => (string) $return->credit_adjustment_amount,
                'status' => $return->status,
                'sale' => [
                    'id' => (int) $return->sale->getKey(),
                    'number' => $return->sale->sale_number,
                    'date' => $return->sale->sale_date?->toDateString(),
                    'amount' => (string) $return->sale->amount,
                ],
                'customer' => [
                    'id' => (int) $return->customer->getKey(),
                    'name' => $return->customer->name_original,
                ],
                'items_count' => $return->items->count(),
                'total_quantity' => (string) $return->items->sum('quantity'),
            ])->values(),
            'meta' => [
                'current_page' => $returns->currentPage(),
                'last_page' => $returns->lastPage(),
                'per_page' => $returns->perPage(),
                'total' => $returns->total(),
            ],
        ]);
    }

    public function show(int $return): JsonResponse
    {
        $customerReturn = \App\Models\CustomerReturn::query()
            ->with([
                'sale:id,sale_number,sale_date,amount,sale_payment_choice',
                'customer:id,name_original,name_hi,name_en',
                'items.dispositions.product:id,name',
                'items.dispositions.batch:id,batch_code,expiry_date',
                'settlements',
                'refundAllocations.payment:id,payment_number,payment_date,payment_type,amount',
                'refundAllocations.allocationItem:id,component_type,amount',
            ])
            ->findOrFail($return);

        Gate::authorize('view', $customerReturn->sale);

        return response()->json(['data' => $this->detailData($customerReturn)]);
    }

    public function history(int $return): JsonResponse
    {
        $customerReturn = \App\Models\CustomerReturn::query()
            ->with(['sale:id,sale_number,sale_date', 'createdBy:id,name', 'postedBy:id,name'])
            ->findOrFail($return);

        Gate::authorize('view', $customerReturn->sale);

        return response()->json([
            'data' => [
                'id' => (int) $customerReturn->getKey(),
                'return_number' => $customerReturn->return_number,
                'status' => $customerReturn->status,
                'sale' => [
                    'id' => (int) $customerReturn->sale->getKey(),
                    'number' => $customerReturn->sale->sale_number,
                ],
                'events' => [[
                    'event' => 'POSTED',
                    'occurred_at' => $customerReturn->posted_at?->toIso8601String(),
                    'return_date' => $customerReturn->return_date->toDateString(),
                    'actor' => $customerReturn->postedBy ? [
                        'id' => (int) $customerReturn->postedBy->getKey(),
                        'name' => $customerReturn->postedBy->name,
                    ] : null,
                    'created_by' => $customerReturn->createdBy ? [
                        'id' => (int) $customerReturn->createdBy->getKey(),
                        'name' => $customerReturn->createdBy->name,
                    ] : null,
                    'financial_transaction_id' => $customerReturn->financial_transaction_id,
                    'reason' => $customerReturn->reason,
                ]],
            ],
        ]);
    }

    private function detailData(CustomerReturn $return): array
    {
        return [
            'id' => (int) $return->getKey(),
            'return_number' => $return->return_number,
            'status' => $return->status,
            'return_date' => $return->return_date->toDateString(),
            'return_amount' => (string) $return->return_amount,
            'cash_refund_amount' => (string) $return->cash_refund_amount,
            'credit_adjustment_amount' => (string) $return->credit_adjustment_amount,
            'reason' => $return->reason,
            'posted_at' => $return->posted_at?->toIso8601String(),
            'sale' => [
                'id' => (int) $return->sale->getKey(),
                'number' => $return->sale->sale_number,
                'date' => $return->sale->sale_date?->toDateString(),
                'amount' => (string) $return->sale->amount,
            ],
            'customer' => [
                'id' => (int) $return->customer->getKey(),
                'name' => $return->customer->name_original,
            ],
            'items' => $return->items->map(fn ($item): array => [
                'id' => (int) $item->getKey(),
                'sale_item_id' => (int) $item->sale_item_id,
                'product_name' => $item->product_name,
                'unit_name' => $item->unit_name,
                'quantity' => (string) $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'dispositions' => $item->dispositions->map(fn ($disposition): array => [
                    'product_id' => (int) $disposition->product_id,
                    'product_name' => $disposition->product?->name,
                    'batch_id' => $disposition->batch_id === null ? null : (int) $disposition->batch_id,
                    'batch_code' => $disposition->batch?->batch_code,
                    'expiry_date' => $disposition->batch?->expiry_date?->toDateString(),
                    'disposition' => $disposition->disposition,
                    'quantity' => (string) $disposition->quantity,
                ])->values(),
            ])->values(),
            'settlements' => $return->settlements->map(fn ($settlement): array => [
                'type' => $settlement->settlement_type,
                'amount' => (string) $settlement->amount,
            ])->values(),
            'refund_allocations' => $return->refundAllocations->map(fn ($allocation): array => [
                'payment_id' => (int) $allocation->payment_id,
                'payment_number' => $allocation->payment?->payment_number,
                'payment_date' => $allocation->payment?->payment_date?->toDateString(),
                'payment_type' => $allocation->payment?->payment_type,
                'payment_allocation_item_id' => $allocation->payment_allocation_item_id === null ? null : (int) $allocation->payment_allocation_item_id,
                'amount' => (string) $allocation->amount,
            ])->values(),
        ];
    }

    public function eligibility(int $sale, CustomerReturnEligibilityService $eligibility): JsonResponse
    {
        $sale = Sale::query()->findOrFail($sale);
        Gate::authorize('view', $sale);

        if (! in_array(auth()->user()->role, [User::ROLE_OWNER, User::ROLE_MANAGER], true)) {
            throw new AccessDeniedHttpException('केवल Owner और Manager ग्राहक वापसी दर्ज कर सकते हैं।');
        }

        return response()->json(['data' => $eligibility->forSale($sale)]);
    }
}
