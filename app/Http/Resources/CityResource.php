<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\City */
class CityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->localizedName(),
            'lat' => $this->lat,
            'lng' => $this->lng,
            'is_popular' => $this->is_popular,
            'region' => $this->whenLoaded('region', fn () => $this->region->code),
        ];
    }
}
