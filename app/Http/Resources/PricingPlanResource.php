<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\PricingPlan */
class PricingPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->localizedName(),
            'price_uzs' => $this->price_uzs,
            'duration_days' => $this->duration_days,
            'features' => (object) $this->features,
        ];
    }
}
