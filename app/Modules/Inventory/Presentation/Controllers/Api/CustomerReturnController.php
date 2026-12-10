<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Inventory\Application\CustomerReturnEligibilityService;
use App\Modules\Inventory\Application\CustomerReturnPostingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        if (! in_array($actor->role, [User::ROLE_OWNER, User::ROLE_MANAGER], true)) {
            throw new AccessDeniedHttpException('केवल Owner और Manager ग्राहक वापसी दर्ज कर सकते हैं।');
        }

        $idempotencyKey = (string) $request->header('Idempotency-Key', '');
        if ($idempotencyKey === '') {
            return response()->json([
                'message' => 'Idempotency-Key header अनिवार्य है।',
            ], 422);
        }

        $return = $posting->post($actor, $sale, $request->all(), $idempotencyKey);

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
