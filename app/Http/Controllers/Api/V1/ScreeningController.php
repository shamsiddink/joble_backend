<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ScreeningRequest;
use App\Models\Offer;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Вопросы отбора: публичные для формы отклика, изменяет владелец вакансии. */
class ScreeningController extends Controller
{
    public function show(Offer $offer): JsonResponse
    {
        abort_unless($offer->isPublished(), 404);

        return response()->json(['data' => $offer->screening_questions ?? []]);
    }

    public function update(ScreeningRequest $request, Offer $offer, AuditLogger $audit): JsonResponse
    {
        Gate::authorize('manage', $offer);

        $questions = array_map(
            fn (array $question) => array_filter(
                $question,
                fn ($value, $key) => $value !== null || in_array($key, ['rule'], true),
                ARRAY_FILTER_USE_BOTH,
            ),
            $request->validated()['questions'],
        );

        $offer->forceFill(['screening_questions' => array_values($questions)])->save();
        $audit->log($request->user(), $offer, 'screening.updated', ['count' => count($questions)]);

        return response()->json(['data' => $offer->screening_questions]);
    }
}
