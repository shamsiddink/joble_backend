<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Skill */
class SkillResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'level' => $this->whenPivotLoaded('offer_skills', fn () => $this->pivot->level,
                $this->whenPivotLoaded('candidate_skills', fn () => $this->pivot->level)),
            'is_required' => $this->whenPivotLoaded('offer_skills', fn () => (bool) $this->pivot->is_required),
        ];
    }
}
