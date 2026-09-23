<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Category */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->localizedName(),
            'icon' => $this->icon,
            'color_from' => $this->color_from,
            'color_to' => $this->color_to,
            'is_new' => $this->is_new,
            'offers_count' => $this->when(isset($this->offers_count), fn () => (int) $this->offers_count),
        ];
    }
}
