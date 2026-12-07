<?php

namespace App\\Modules\\Inventory\\Presentation\\Controllers\\Web;

use App\\Http\\Controllers\\Controller;
use Illuminate\\View\\View;

class InventoryWorkspaceController extends Controller
{
    public function products(): View
    {
        return view('inventory.index');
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
