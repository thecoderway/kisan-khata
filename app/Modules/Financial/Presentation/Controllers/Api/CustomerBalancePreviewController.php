<?php

namespace App\Modules\Financial\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Modules\Financial\Application\ReadOnlyCustomerBalancePreviewService;
use App\Tenancy\CurrentShop;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CustomerBalancePreviewController extends Controller
{
    public function show(
        int $customer,
        ReadOnlyCustomerBalancePreviewService $preview,
        CurrentShop $currentShop,
    ): JsonResponse {
        $customer = Customer::withTrashed()->findOrFail($customer);
        abort_unless(! $customer->trashed() || $customer->hasFinancialHistory(), 404);
        Gate::authorize('viewCustomerLedger', $customer);

        $today = now($currentShop->require()->timezone)->toImmutable()->startOfDay();

        try {
            return response()->json([
                'data' => $preview->preview($customer, $today),
            ]);
        } catch (DomainException $exception) {
            return response()->json([
                'message' => 'इस ग्राहक का हिसाब अभी नहीं निकल सका। दुकान की लेट फीस सेटिंग जाँचें।',
            ], 422);
        }
    }
}
