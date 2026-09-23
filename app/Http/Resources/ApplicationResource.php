<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Application */
class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $employerView = $request->is('api/v1/employer/*', 'api/v1/admin/*');

        return [
            'id' => $this->id,
            'status' => $this->status,
            'offer' => $this->whenLoaded('offer', fn () => [
                'id' => $this->offer->public_id,
                'title' => $this->offer->title,
                'company' => $this->offer->relationLoaded('company') ? $this->offer->company->name : null,
                'status' => $this->offer->status,
            ]),
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'cover_letter' => $this->cover_letter,
            'expected_salary' => $this->expected_salary !== null ? (float) $this->expected_salary : null,
            'expected_currency' => $this->expected_currency ? trim($this->expected_currency) : null,
            'cv' => $this->whenLoaded('cv', fn () => $this->cv ? [
                'name' => $this->cv->original_name,
                'mime' => $this->cv->mime,
                'size_bytes' => $this->cv->size_bytes,
                'download_url' => $employerView ? route('employer.applications.cv', $this->id) : null,
            ] : null),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($e) => [
                'from_status' => $e->from_status,
                'to_status' => $e->to_status,
                // Внутренние комментарии рекрутера кандидату не показываем
                'comment' => $employerView ? $e->comment : null,
                'created_at' => $e->created_at,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
