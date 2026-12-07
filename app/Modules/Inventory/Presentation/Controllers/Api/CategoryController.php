<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Application\ManageCategory;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductCategory;
use App\Modules\Inventory\Presentation\Requests\CategoryRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Product::class);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
            'pageSize' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = ProductCategory::query()->orderBy('name');
        $status = $validated['status'] ?? 'active';
        if (! $request->user()->can('manageInventoryCategories')) {
            $status = 'active';
        }
        if ($status !== 'all') {
            $query->where('is_active', $status === 'active');
        }
        if (($validated['q'] ?? '') !== '') {
            $query->where('name', 'like', '%'.trim($validated['q']).'%');
        }

        if (isset($validated['pageSize'])) {
            return response()->json($query->paginate((int) $validated['pageSize'])->through(
                fn (ProductCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'is_active' => $category->is_active,
                ],
            ));
        }

        return response()->json(['data' => $query->get(['id', 'name', 'is_active'])]);
    }

    public function store(CategoryRequest $request, ManageCategory $manage): JsonResponse
    {
        $category = $manage->create($request->user(), $request->validated(), $request->ip(), $request->userAgent());

        return response()->json(['data' => $category], 201);
    }

    public function update(CategoryRequest $request, int $category, ManageCategory $manage)
    {
        $category = ProductCategory::query()->findOrFail($category);

        return response()->json(['data' => $manage->update($request->user(), $category, $request->validated(), $request->ip(), $request->userAgent())]);
    }

    public function activate(Request $request, int $category, ManageCategory $manage)
    {
        Gate::authorize('manageInventoryCategories');
        $category = ProductCategory::query()->findOrFail($category);

        return response()->json(['data' => $manage->setActive($request->user(), $category, true, $request->ip(), $request->userAgent())]);
    }

    public function deactivate(Request $request, int $category, ManageCategory $manage)
    {
        Gate::authorize('manageInventoryCategories');
        $category = ProductCategory::query()->findOrFail($category);

        return response()->json(['data' => $manage->setActive($request->user(), $category, false, $request->ip(), $request->userAgent())]);
    }
}
