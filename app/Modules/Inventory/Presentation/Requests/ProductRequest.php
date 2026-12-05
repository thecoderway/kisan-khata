<?php

namespace App\Modules\Inventory\Presentation\Requests;

use App\Modules\Inventory\Domain\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $id = $this->route('product');

        if ($id !== null) {
            $product = Product::query()->find($id);

            return $product !== null && ($this->user()?->can('update', $product) ?? false);
        }

        return $this->user()?->can('create', Product::class) ?? false;
    }

    public function rules(): array
    {
        $shopId = (int) $this->user()->shop_id;
        $productId = $this->route('product');
        $currentProduct = $productId ? Product::query()->find($productId) : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'product_code' => [
                'nullable', 'string', 'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && trim($value) === '') {
                        return;
                    }
                    if (is_string($value) && preg_match('/[\x00-\x20\x7F]/', trim($value))) {
                        $fail('उत्पाद कोड में खाली स्थान या नियंत्रण अक्षर नहीं हो सकते।');
                    }
                },
                Rule::unique('products', 'product_code')->where('shop_id', $shopId)->ignore($currentProduct?->getKey()),
            ],
            'category_id' => [
                'nullable', 'integer',
                Rule::exists('product_categories', 'id')->where('shop_id', $shopId)->where(function ($query) use ($currentProduct): void {
                    $query->where('is_active', true);
                    if ($currentProduct) {
                        $query->orWhere('id', $currentProduct->category_id);
                    }
                }),
            ],
            'unit_id' => [
                'required', 'integer',
                Rule::exists('units', 'id')->where('shop_id', $shopId)->where(function ($query) use ($currentProduct): void {
                    $query->where('is_active', true);
                    if ($currentProduct) {
                        $query->orWhere('id', $currentProduct->unit_id);
                    }
                }),
            ],
            'selling_price' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'minimum_stock_qty' => ['nullable', 'integer', 'min:0'],
            'expiry_applicable' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('product_code'))) {
            $this->merge(['product_code' => trim($this->input('product_code')) ?: null]);
        }
    }
}
