<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\Password;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            ...$request->safe()->only(['full_name', 'email', 'password', 'phone']),
            'locale' => $request->input('locale', app()->getLocale()),
        ])->refresh();

        return $this->tokenResponse($user, $request->input('device_name', 'api'), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', mb_strtolower($request->input('email')))->first();

        if (! $user || ! $user->password || ! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        abort_if($user->is_blocked, 403, 'Account is blocked.');

        $user->forceFill(['last_login_at' => now()])->save();

        return $this->tokenResponse($user, $request->input('device_name', 'api'));
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('companies', 'candidateProfile'));
    }

    private function tokenResponse(User $user, string $device, int $status = 200): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken($device)->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->load('companies', 'candidateProfile')),
        ], $status);
    }

    /** Письмо со ссылкой на смену пароля. Ответ одинаковый для любой почты — чтобы не раскрывать, кто зарегистрирован. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => mb_strtolower($request->input('email'))]);

        return response()->json(['message' => 'Если такая почта есть, мы отправили письмо со ссылкой.']);
    }

    /** Смена пароля по токену из письма: все выданные токены Sanctum отзываются. */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', Rules\Password::defaults(), 'confirmed'],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();
                $user->tokens()->delete();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'Ссылка недействительна или устарела.']);
        }

        return response()->json(['message' => 'Пароль изменён, войдите заново.']);
    }
}
