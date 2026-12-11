<?php

namespace App\Modules\Financial\Presentation\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\InterestPolicy;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class FinancialWorkspaceController extends Controller
{
    public function __invoke(string $section): View
    {
        abort_unless(in_array($section, ['sales', 'payments', 'cash-movements', 'ledger', 'interest', 'interest-history', 'reconciliation', 'audit'], true), 404);

        if (in_array($section, ['interest', 'interest-history', 'reconciliation', 'audit'], true)) {
            abort_unless(auth()->user()->role === User::ROLE_OWNER, 403);
        }

        $villages = DB::table('customers as c')->join('villages as v', 'v.villageCode', '=', 'c.village_code')
            ->where('c.shop_id', auth()->user()->shop_id)->whereNotNull('c.village_code')
            ->select('v.villageCode', 'v.villageNameLocal', 'v.villageNameEnglish', 'v.subdistrictNameLocal', 'v.subdistrictNameEnglish', 'v.districtNameLocal', 'v.districtNameEnglish')->distinct()
            ->orderBy('v.districtNameLocal')->orderBy('v.subdistrictNameLocal')->orderBy('v.villageNameLocal')->get();

        if ($section === 'sales') {
            Gate::authorize('viewAny', Sale::class);
        } elseif (in_array($section, ['payments', 'cash-movements'], true)) {
            Gate::authorize('viewAny', Payment::class);
        } elseif ($section === 'ledger') {
            Gate::authorize('viewAny', Customer::class);
        } elseif ($section === 'interest') {
            Gate::authorize('viewAny', InterestPolicy::class);
        } elseif ($section === 'reconciliation') {
            Gate::authorize('viewReconciliation');
        } elseif ($section === 'audit') {
            Gate::authorize('viewFinancialAudit');
        }

        return view('financial.workspace', compact('section', 'villages'));
    }
}
