<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Application\ManageUnit;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Unit;
use App\Modules\Inventory\Presentation\Requests\UnitRequest;
use App\Modules\Inventory\Presentation\Resources\UnitResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UnitController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Product::class);
        $query = Unit::query()->orderBy('unit_group')->orderBy('name');
        if ($request->user()->can('manageInventoryUnits') === false || $request->boolean('include_inactive') === false) {
            $query->where('is_active', true);
        }

        return UnitResource::collection($query->get());
    }

    public function store(UnitRequest $request, ManageUnit $manage): UnitResource
    {
        return new UnitResource($manage->createCustom($request->user(), $request->validated(), $request->ip(), $request->userAgent()));
    }

    public function update(UnitRequest $request, int $unit, ManageUnit $manage): UnitResource
    {
        $model = Unit::query()->findOrFail($unit);

        return new UnitResource($manage->update($request->user(), $model, $request->validated(), $request->ip(), $request->userAgent()));
    }

    public function activate(Request $request, int $unit, ManageUnit $manage): UnitResource
    {
        Gate::authorize('manageInventoryUnits');
        $model = Unit::query()->findOrFail($unit);

        return new UnitResource($manage->setActive($request->user(), $model, true, $request->ip(), $request->userAgent()));
    }

    public function deactivate(Request $request, int $unit, ManageUnit $manage): UnitResource
    {
        Gate::authorize('manageInventoryUnits');
        $model = Unit::query()->findOrFail($unit);

        return new UnitResource($manage->setActive($request->user(), $model, false, $request->ip(), $request->userAgent()));
    }
}
