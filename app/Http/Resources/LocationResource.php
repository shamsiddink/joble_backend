<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\OfferLocation */
class LocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'city' => $this->city->slug,
            'city_name' => $this->city->localizedName(),
            'region' => $this->city->region->code,
            'address' => $this->address,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'is_primary' => $this->is_primary,
        ];
    }
}
