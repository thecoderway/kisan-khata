<?php

namespace App\Modules\Customers\Presentation\Controllers\Api;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_code' => $this->customer_code,
            'name_original' => $this->name_original,
            'name_original_language' => $this->name_original_language,
            'name_hi' => $this->name_hi,
            'name_en' => $this->name_en,
            'mobile' => $this->mobile,
            'location' => [
                'village_code' => $this->village_code,
            ],
            'status' => $this->status,
            'deleted_at' => $this->deleted_at?->toISOString(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
