<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/** Форма ответа совпадает с типом Cv во фронтенде (src/lib/cv/types.ts) */
class CvResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $cv = $this->resource;

        return [
            'id' => $cv->id,
            'title' => $cv->title,
            'is_default' => $cv->is_default,
            'template' => $cv->template,
            'personal' => [
                'full_name' => $cv->full_name,
                'headline' => $cv->headline,
                // Фото — личные данные: только временная подписанная ссылка, без публичного пути
                'photo_url' => $cv->photo_path ? URL::temporarySignedRoute('cvs.photo', now()->addHour(), ['cv' => $cv->id]) : null,
                'email' => $cv->email,
                'phone' => $cv->phone,
                'city' => $cv->city,
                'linkedin' => $cv->linkedin,
                'github' => $cv->github,
                'portfolio' => $cv->portfolio,
            ],
            'summary' => (string) $cv->summary,
            'experiences' => $cv->experiences->map(fn ($e) => [
                'id' => (string) $e->id, 'company' => $e->company, 'position' => $e->job_title, 'city' => $e->city,
                'start' => (string) $e->start_month, 'end' => $e->end_month, 'current' => $e->is_current, 'description' => (string) $e->description,
            ])->values(),
            'education' => $cv->educations->map(fn ($e) => [
                'id' => (string) $e->id, 'institution' => $e->institution, 'degree' => $e->degree, 'field' => $e->field,
                'start' => (string) $e->start_month, 'end' => $e->end_month,
            ])->values(),
            'skills' => $cv->skills->map(fn ($s) => ['id' => (string) $s->id, 'name' => $s->name])->values(),
            'languages' => $cv->languages->map(fn ($l) => ['id' => (string) $l->id, 'name' => $l->name, 'level' => $l->level])->values(),
            'certifications' => $cv->certifications->map(fn ($c) => [
                'id' => (string) $c->id, 'name' => $c->name, 'issuer' => $c->issuer, 'date' => (string) $c->issued_month, 'url' => $c->url,
            ])->values(),
            'projects' => $cv->projects->map(fn ($p) => [
                'id' => (string) $p->id, 'name' => $p->name, 'role' => $p->role, 'url' => $p->url, 'description' => (string) $p->description,
            ])->values(),
            'created_at' => $cv->created_at?->toIso8601String(),
            'updated_at' => $cv->updated_at?->toIso8601String(),
        ];
    }
}
