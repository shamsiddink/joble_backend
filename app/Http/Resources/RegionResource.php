<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Region */
class RegionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->localizedName(),
            'lat' => $this->lat,
            'lng' => $this->lng,
            'offers_count' => $this->when(isset($this->offers_count), fn () => (int) $this->offers_count),
            'cities' => CityResource::collection($this->whenLoaded('cities')),
        ];
    }
}
