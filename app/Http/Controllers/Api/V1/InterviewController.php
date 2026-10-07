<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\InterviewExperience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Истории собеседований на странице компании.
 * Публично отдаются только прошедшие модерацию; присылать может вошедший пользователь.
 */
class InterviewController extends Controller
{
    public function index(Company $company): JsonResponse
    {
        $stories = $company->interviews()
            ->where('status', 'approved')
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn (InterviewExperience $story) => [
                'id' => $story->id,
                'role' => $story->role,
                'stages' => $story->stages ?? [],
                'questions' => $story->questions,
                'difficulty' => $story->difficulty,
                'result' => $story->result,
                'at' => $story->happened_at?->toIso8601ZuluString() ?? $story->created_at?->toIso8601ZuluString(),
            ]);

        return response()->json(['data' => $stories]);
    }

    public function store(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', 'max:150'],
            'stages' => ['nullable', 'array', 'max:12'],
            'stages.*' => ['string', 'max:60'],
            'questions' => ['nullable', 'string', 'max:3000'],
            'difficulty' => ['nullable', 'integer', 'between:1,5'],
            'result' => ['nullable', 'string', 'max:20'],
            'at' => ['nullable', 'date'],
        ]);

        $story = new InterviewExperience([
            'role' => $data['role'],
            'stages' => $data['stages'] ?? [],
            'questions' => $data['questions'] ?? null,
            'difficulty' => $data['difficulty'] ?? 3,
            'result' => $data['result'] ?? null,
            'happened_at' => $data['at'] ?? now(),
        ]);
        $story->company()->associate($company);
        $story->user_id = $request->user()?->id;
        $story->save();

        // Истории проходят модерацию в админке, поэтому сразу их не показываем
        return response()->json(['data' => ['status' => 'pending']], 201);
    }
}
