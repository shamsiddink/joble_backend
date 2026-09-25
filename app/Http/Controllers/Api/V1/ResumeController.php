<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ResumeVisibility;
use App\Http\Controllers\Controller;
use App\Http\Resources\ResumeResource;
use App\Models\Resume;

/** Публичная страница резюме: только опубликованные и открытые. */
class ResumeController extends Controller
{
    public function show(Resume $resume): ResumeResource
    {
        abort_unless(
            $resume->status?->value === 'published'
                && in_array($resume->visibility, [ResumeVisibility::Public, ResumeVisibility::Link], true),
            404,
        );

        $resume->increment('views_count');

        return new ResumeResource($resume->load(['category', 'city', 'experiences', 'educations', 'languages', 'skills']));
    }
}
