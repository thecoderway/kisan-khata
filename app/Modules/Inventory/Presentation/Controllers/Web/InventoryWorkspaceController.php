<?php

namespace App\Modules\Inventory\Presentation\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class InventoryWorkspaceController extends Controller
{
    public function __invoke(): View
    {
        return view('inventory.index');
    }
}
