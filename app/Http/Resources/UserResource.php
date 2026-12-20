<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Return only the profile fields required by the authenticated app.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'role' => $this->role,
            'shop_id' => $this->shop_id,
            'shop' => $this->whenLoaded('shop', fn (): array => [
                'id' => $this->shop->id,
                'name' => $this->shop->name,
            ]),
        ];
    }
}
