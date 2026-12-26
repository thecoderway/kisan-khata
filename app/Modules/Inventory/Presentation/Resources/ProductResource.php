<?php

namespace App\Modules\Inventory\Presentation\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'product_code' => $this->product_code,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null),
            'unit' => $this->whenLoaded('unit', fn () => ['id' => $this->unit->id, 'name' => $this->unit->name, 'unit_code' => $this->unit->unit_code, 'unit_group' => $this->unit->unit_group]),
            'selling_price' => $this->selling_price,
            'available_quantity' => $this->when(
                array_key_exists('available_quantity', $this->resource->getAttributes()),
                fn () => $this->available_quantity,
            ),
            'minimum_stock_qty' => $this->minimum_stock_qty,
            'expiry_applicable' => $this->expiry_applicable,
            'expiry_alert_days' => $this->expiry_alert_days,
            'is_active' => $this->is_active,
            'barcodes' => $this->whenLoaded('barcodes', fn () => $this->barcodes->map(fn ($barcode) => [
                'id' => $barcode->id,
                'barcode_value' => $barcode->barcode_value,
                'symbology' => $barcode->symbology,
            ])),
        ];
    }
}
