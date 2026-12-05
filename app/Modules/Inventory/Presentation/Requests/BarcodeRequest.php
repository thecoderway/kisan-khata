<?php

namespace App\Modules\Inventory\Presentation\Requests;

use App\Modules\Inventory\Domain\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $productId = $this->route('product');
        $product = $productId instanceof Product ? $productId : Product::query()->find($productId);

        return $product !== null && ($this->user()?->can('manageBarcodes', $product) ?? false);
    }

    public function rules(): array
    {
        return [
            'barcode_value' => [
                'required', 'string', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $normalized = trim((string) $value);
                    if ($normalized === '' || preg_match('/[\s\x00-\x1F\x7F]/u', $normalized)) {
                        $fail('बारकोड खाली नहीं हो सकता और उसमें बीच में खाली स्थान या नियंत्रण अक्षर नहीं हो सकते।');
                    }
                },
            ],
            'symbology' => ['nullable', 'string', Rule::in(['EAN_8', 'EAN_13', 'UPC_A', 'CODE_128', 'OTHER'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('barcode_value'))) {
            $this->merge(['barcode_value' => trim($this->input('barcode_value'))]);
        }
    }
}
