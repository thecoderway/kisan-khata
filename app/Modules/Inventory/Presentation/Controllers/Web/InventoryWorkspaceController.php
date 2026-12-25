<?php

namespace App\Modules\Inventory\Presentation\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryWorkspaceController extends Controller
{
    public function products(): View
    {
        return view('inventory.index');
    }

    public function stock(Request $request): View|RedirectResponse
    {
        return match ($request->query('section')) {
            'suppliers' => redirect()->route('suppliers.index'),
            'settings' => redirect()->route('inventory.stock-settings'),
            default => view('inventory.stock'),
        };
    }

    public function suppliers(): View
    {
        return view('inventory.suppliers');
    }

    public function stockSettings(): View
    {
        return view('inventory.stock-settings');
    }

    public function categories(): View
    {
        return view('inventory.master', ['master' => 'categories', 'title' => 'श्रेणियाँ']);
    }

    public function units(): View
    {
        return view('inventory.master', ['master' => 'units', 'title' => 'इकाइयाँ']);
    }
}
