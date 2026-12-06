<?php

namespace App\Modules\Inventory\Presentation\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Application\ManageProductBarcodes;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBarcode;
use App\Modules\Inventory\Presentation\Requests\BarcodeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BarcodeController extends Controller
{
    public function store(BarcodeRequest $request, int $product, ManageProductBarcodes $manage): JsonResponse
    {
        $model = Product::query()->findOrFail($product);
        $barcode = $manage->add($request->user(), $model, $request->validated(), $request->ip(), $request->userAgent());

        return response()->json(['data' => [
            'id' => $barcode->id,
            'barcode_value' => $barcode->barcode_value,
            'symbology' => $barcode->symbology,
        ]], 201);
    }

    public function destroy(Request $request, int $product, int $barcode, ManageProductBarcodes $manage): JsonResponse
    {
        $model = Product::query()->findOrFail($product);
        Gate::authorize('manageBarcodes', $model);
        $barcodeModel = ProductBarcode::query()->whereNull('removed_at')->findOrFail($barcode);
        $manage->remove($request->user(), $model, $barcodeModel, $request->ip(), $request->userAgent());

        return response()->json(['message' => 'बारकोड हटा दिया गया है।']);
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:255'],
        ]);
        $value = trim($validated['barcode']);
        if ($value === '' || preg_match('/[\s\x00-\x1F\x7F]/u', $value)) {
            return response()->json(['message' => 'अमान्य बारकोड।'], 422);
        }

        $barcode = ProductBarcode::query()->whereNull('removed_at')->where('normalized_value', $value)->first();

        if (! $barcode) {
            return response()->json(['message' => 'इस बारकोड का कोई सक्रिय उत्पाद नहीं मिला।'], 404);
        }

        $product = Product::query()->where('is_active', true)->with(['unit', 'category'])->find($barcode->product_id);

        if (! $product) {
            return response()->json(['message' => 'इस बारकोड का कोई सक्रिय उत्पाद नहीं मिला।'], 404);
        }

        return response()->json(['data' => [
            'id' => $product->id,
            'name' => $product->name,
            'product_code' => $product->product_code,
            'selling_price' => $product->selling_price,
            'unit' => ['id' => $product->unit->id, 'name' => $product->unit->name, 'unit_code' => $product->unit->unit_code],
            'category' => $product->category ? ['id' => $product->category->id, 'name' => $product->category->name] : null,
        ]]);
    }
}
