<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CandidateProfile */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'headline' => $this->headline,
            'experience_level' => $this->experience_level,
            'city' => $this->city?->slug,
            'desired_salary' => $this->desired_salary !== null ? (float) $this->desired_salary : null,
            'desired_currency' => $this->desired_currency ? trim($this->desired_currency) : null,
            'open_to_remote' => $this->open_to_remote,
            'about' => $this->about,
            'links' => (object) ($this->links ?? []),
            'skills' => SkillResource::collection($this->user->skills),
            'cv' => $this->cv ? [
                'name' => $this->cv->original_name,
                'mime' => $this->cv->mime,
                'size_bytes' => $this->cv->size_bytes,
                'uploaded_at' => $this->cv->created_at,
            ] : null,
            'updated_at' => $this->updated_at,
        ];
    }
}
