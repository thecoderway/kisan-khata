<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Application\ProductDirectoryQuery;
use App\Modules\Inventory\Application\SaveProduct;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Presentation\Requests\ProductRequest;
use App\Modules\Inventory\Presentation\Resources\ProductResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function index(Request $request, ProductDirectoryQuery $directory)
    {
        Gate::authorize('viewAny', Product::class);

        return ProductResource::collection($directory->paginate($request));
    }

    public function store(ProductRequest $request, SaveProduct $save): JsonResponse
    {
        $product = $save->create($request->user(), $request->validated(), $request->ip(), $request->userAgent());

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function show(int $product): ProductResource
    {
        $product = Product::query()->with(['category', 'unit', 'barcodes'])->findOrFail($product);
        Gate::authorize('view', $product);

        return new ProductResource($product);
    }

    public function update(ProductRequest $request, int $product, SaveProduct $save): ProductResource
    {
        $product = Product::query()->findOrFail($product);
        $product = $save->update($request->user(), $product, $request->validated(), $request->ip(), $request->userAgent());

        return new ProductResource($product);
    }

    public function activate(Request $request, int $product, SaveProduct $save): ProductResource
    {
        $product = Product::query()->findOrFail($product);
        Gate::authorize('update', $product);

        return new ProductResource($save->setActive($request->user(), $product, true, $request->ip(), $request->userAgent()));
    }

    public function deactivate(Request $request, int $product, SaveProduct $save): ProductResource
    {
        $product = Product::query()->findOrFail($product);
        Gate::authorize('update', $product);

        return new ProductResource($save->setActive($request->user(), $product, false, $request->ip(), $request->userAgent()));
    }
}
