<?php

namespace App\Modules\Inventory\Presentation\Requests;

use App\Modules\Inventory\Domain\Models\ProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageInventoryCategories') ?? false;
    }

    public function messages(): array\n    {\n        return ['name.unique' => 'इस नाम की श्रेणी पहले से मौजूद है।'];\n    }\n\n    public function attributes(): array\n    {\n        return ['name' => 'श्रेणी का नाम'];\n    }\n\n    public function rules(): array
    {
        $shopId = (int) $this->user()->shop_id;
        $category = $this->route('category');
        $categoryId = $category instanceof ProductCategory ? $category->getKey() : $category;

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('product_categories', 'name')->where('shop_id', $shopId)->ignore($categoryId),
            ],
        ];
    }
}
