<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** Полное резюме: блоки опыта, образования, языков, навыков и контакты. */
class ResumeResource extends ResumeCardResource
{
    public function toArray(Request $request): array
    {
        // Контакты видит владелец и работодатель, открывший резюме; в публичной выдаче их нет
        $showContacts = $request->user()?->id === $this->user_id || $request->is('api/v1/employer/*');

        return array_merge(parent::toArray($request), [
            'about' => $this->about,
            'relocation' => $this->relocation,
            'travel_ready' => $this->travel_ready,
            'employment_types' => $this->employment_types ?? [],
            'work_modes' => $this->work_modes ?? [],
            'city' => $this->city?->slug,
            'city_name' => $this->city?->localizedName(),
            'photo_url' => null,
            'contacts' => $showContacts ? (object) ($this->contacts ?? []) : null,
            'owner' => $showContacts ? ['full_name' => $this->user?->full_name, 'email' => $this->user?->email] : null,
            'experiences' => $this->experiences->map(fn ($experience) => [
                'company' => $experience->company,
                'position' => $experience->position,
                'city' => $experience->city,
                'website' => $experience->website,
                'started_on' => $experience->started_on?->toDateString(),
                'finished_on' => $experience->finished_on?->toDateString(),
                'is_current' => $experience->isCurrent(),
                'description' => $experience->description,
            ]),
            'educations' => $this->educations->map(fn ($education) => [
                'kind' => $education->kind,
                'institution' => $education->institution,
                'faculty' => $education->faculty,
                'degree' => $education->degree,
                'finished_year' => $education->finished_year,
            ]),
            'languages' => $this->languages->map(fn ($language) => [
                'code' => $language->code,
                'level' => $language->level,
            ]),
            'skills' => SkillResource::collection($this->skills),
            'cv' => $this->cv ? [
                'name' => $this->cv->original_name,
                'mime' => $this->cv->mime,
                'size_bytes' => $this->cv->size_bytes,
            ] : null,
            'created_at' => $this->created_at,
        ]);
    }
}
