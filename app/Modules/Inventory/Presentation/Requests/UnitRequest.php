<?php

namespace App\Modules\Inventory\Presentation\Requests;

use App\Modules\Inventory\Domain\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageInventoryUnits') ?? false;
    }

    public function rules(): array
    {
        $shopId = (int) $this->user()->shop_id;
        $unit = $this->route('unit');
        $unitId = $unit instanceof Unit ? $unit->getKey() : $unit;

        return [
            'name' => [
                'required', 'string', 'max:100',
                'regex:/^[\p{Devanagari}\p{M}\s]+$/u',
                Rule::unique('units', 'name')->where('shop_id', $shopId)->ignore($unitId),
            ],
            'unit_code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/',
                Rule::unique('units', 'unit_code')->where('shop_id', $shopId)->ignore($unitId),
            ],
            'unit_group' => ['nullable', 'string', Rule::in(['mass', 'volume', 'length', 'area', 'count', 'packaging', 'agriculture', 'custom'])],
        ];
    }
}
