<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Полная вакансия: карточка + описание, все вилки, адреса и навыки с уровнями.
 *
 * @mixin \App\Models\Offer
 */
class OfferResource extends OfferCardResource
{
    public function toArray(Request $request): array
    {
        $isOwnerView = $request->is('api/v1/employer/*', 'api/v1/admin/*');

        return array_merge(parent::toArray($request), [
            'description' => $this->description,
            'salaries' => SalaryResource::collection($this->salaries),
            'locations' => LocationResource::collection($this->locations),
            'skills' => SkillResource::collection($this->skills),
            'apply' => [
                'method' => $this->apply_method,
                'url' => $this->apply_url,
                'email' => $this->apply_email,
            ],
            'expires_at' => $this->expires_at,
            // Подробности вакансии
            'details' => [
                'responsibilities' => $this->responsibilities,
                'requirements' => $this->requirements,
                'nice_to_have' => $this->nice_to_have,
                'benefits' => $this->benefits ?? [],
                'languages' => $this->languages ?? [],
                'interview_steps' => $this->interview_steps ?? [],
                'work_schedule' => $this->work_schedule,
                'hours_per_week' => $this->hours_per_week,
                'probation_months' => $this->probation_months,
                'vacancies_count' => $this->vacancies_count,
                'team_size' => $this->team_size,
                'education_level' => $this->education_level,
                'travel_required' => $this->travel_required,
                'accepts_students' => $this->accepts_students,
                'accepts_disabled' => $this->accepts_disabled,
            ],
            $this->mergeWhen($isOwnerView, fn () => [
                'rejection_reason' => $this->rejection_reason,
                'featured_until' => $this->featured_until,
                'created_at' => $this->created_at,
                'updated_at' => $this->updated_at,
            ]),
        ]);
    }
}
