<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Анонимный режим кандидата: каким банкам не показывать профиль и CV
 * и нужно ли скрывать имя с контактами в откликах до согласия.
 */
class PrivacyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->candidateProfile;

        return response()->json(['data' => [
            'anonymous' => (bool) ($profile->anonymous ?? false),
            'hidden_banks' => $profile->hidden_banks ?? [],
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'anonymous' => ['required', 'boolean'],
            'hidden_banks' => ['present', 'array', 'max:50'],
            'hidden_banks.*' => ['string', 'max:120', 'distinct'],
        ]);

        $profile = $request->user()->candidateProfile()->firstOrCreate([]);
        $profile->forceFill([
            'anonymous' => $data['anonymous'],
            'hidden_banks' => array_values($data['hidden_banks']),
        ])->save();

        return $this->show($request);
    }
}
