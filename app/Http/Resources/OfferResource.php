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
            // Контакт рекрутера: открыт или нет — решает правило банка (Offer::recruiterContactFor)
            'recruiter' => $this->recruiterContactFor($request->user('sanctum'), $isOwnerView),
            // Поля формы — только кабинету банка и модераторам
            'recruiter_form' => $this->when($isOwnerView, fn () => [
                'name' => $this->recruiter_name,
                'phone' => $this->recruiter_phone,
                'telegram' => $this->recruiter_telegram,
                'visibility' => $this->contact_visibility,
            ]),
            'screening_questions' => $this->screening_questions ?? [],
            // Чтобы страница вакансии показала «вы уже откликнулись» вместо кнопки
            // Маршрут публичный, поэтому пользователя берём у guard-а sanctum
            'my_application' => $this->when($request->user('sanctum') !== null, function () use ($request) {
                $application = \App\Models\Application::where('offer_id', $this->id)
                    ->where('user_id', $request->user('sanctum')->id)
                    ->with('conversation')
                    ->latest('id')
                    ->first();

                return $application ? [
                    'id' => $application->id,
                    'status' => \App\Services\ChatService::publicStatus($application->status?->value),
                    'conversation_id' => $application->conversation?->id,
                    'created_at' => $application->created_at,
                ] : null;
            }),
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
