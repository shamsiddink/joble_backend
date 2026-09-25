<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Короткая карточка резюме — для списка кандидата и поиска работодателя. */
class ResumeCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'title' => $this->title,
            'category' => $this->whenLoaded('category', fn () => $this->category?->slug),
            'experience_level' => $this->experience_level,
            'experience_months' => $this->relationLoaded('experiences') ? $this->experienceMonths() : null,
            'city' => $this->whenLoaded('city', fn () => $this->city?->localizedName()),
            'salary_expectation' => $this->salary_expectation !== null ? (float) $this->salary_expectation : null,
            'salary_currency' => $this->salary_currency ? trim($this->salary_currency) : null,
            'skills' => $this->whenLoaded('skills', fn () => $this->skills->pluck('name')),
            'status' => $this->status,
            'visibility' => $this->visibility,
            'views_count' => $this->views_count,
            'published_at' => $this->published_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
