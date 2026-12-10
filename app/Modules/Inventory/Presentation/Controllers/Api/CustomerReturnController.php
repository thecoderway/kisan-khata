<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Inventory\Application\CustomerReturnEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CustomerReturnController extends Controller
{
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
