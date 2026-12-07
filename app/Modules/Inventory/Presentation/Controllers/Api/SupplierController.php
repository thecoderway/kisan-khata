<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Inventory\Application\InventoryAudit;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $query = Supplier::query()->orderBy('name');
        $status = $validated['status'] ?? 'active';
        if (! $request->user()->can('create', Product::class)) {
            $status = 'active';
        }
        if ($status !== 'all') {
            $query->where('is_active', $status === 'active');
        }
        if (($validated['q'] ?? '') !== '') {
            $query->where('name', 'like', '%'.trim($validated['q']).'%');
        }

        return response()->json(['data' => $query->get(['id', 'name', 'is_active'])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $request->validate(['name' => ['required', 'string', 'max:160']]);

        $supplier = DB::transaction(function () use ($request, $validated): Supplier {
            $supplier = Supplier::query()->create([
                'name' => trim($validated['name']),
                'is_active' => true,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            app(InventoryAudit::class)->record(
                $request->user(), 'inventory.supplier.created', $supplier, null,
                ['name' => $supplier->name, 'is_active' => true], $request->ip(), $request->userAgent(),
            );

            return $supplier;
        });

        return response()->json(['data' => $supplier], 201);
    }

    public function update(Request $request, int $supplier): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $request->validate(['name' => ['required', 'string', 'max:160']]);

        $supplier = DB::transaction(function () use ($request, $supplier, $validated): Supplier {
            $model = Supplier::query()->whereKey($supplier)->lockForUpdate()->firstOrFail();
            $before = ['name' => $model->name];
            $model->name = trim($validated['name']);
            if ($model->isDirty('name')) {
                $model->updated_by = $request->user()->id;
                $model->save();
                app(InventoryAudit::class)->record(
                    $request->user(), 'inventory.supplier.updated', $model, $before,
                    ['name' => $model->name], $request->ip(), $request->userAgent(),
                );
            }

            return $model;
        });

        return response()->json(['data' => $supplier]);
    }

    public function setActive(Request $request, int $supplier, bool $active): JsonResponse
    {
        Gate::authorize('create', Product::class);

        $supplier = DB::transaction(function () use ($request, $supplier, $active): Supplier {
            $model = Supplier::query()->whereKey($supplier)->lockForUpdate()->firstOrFail();
            if ($model->is_active === $active) {
                return $model;
            }

            $before = ['is_active' => $model->is_active];
            $model->is_active = $active;
            $model->updated_by = $request->user()->id;
            $model->save();
            app(InventoryAudit::class)->record(
                $request->user(), $active ? 'inventory.supplier.activated' : 'inventory.supplier.deactivated',
                $model, $before, ['is_active' => $active], $request->ip(), $request->userAgent(),
            );

            return $model;
        });

        return response()->json(['data' => $supplier]);
    }

    public function activate(Request $request, int $supplier): JsonResponse
    {
        return $this->setActive($request, $supplier, true);
    }

    public function deactivate(Request $request, int $supplier): JsonResponse
    {
        return $this->setActive($request, $supplier, false);
    }
}
