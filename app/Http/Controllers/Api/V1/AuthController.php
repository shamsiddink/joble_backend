<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\EmailCodeLogin;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly EmailCodeLogin $codes) {}

    /**
     * Первый шаг входа: как входить с этой почтой.
     * code — сотрудник банка или почта на домене банка (только код), password — остальные (пароль, код или соцсети).
     */
    public function identify(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);

        return response()->json(['data' => ['method' => $this->codes->method($request->input('email'))]]);
    }

    /** Отправить код входа на почту. Ответ одинаковый для любой почты */
    public function sendCode(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email:rfc', 'max:255']], [
            'email.*' => BankVerification::text('Pochta manzilini toʻgʻri kiriting.', 'Укажите правильный адрес почты.', 'Enter a valid email address.'),
        ]);
        $this->codes->send($request->input('email'), $request->ip());

        return response()->json([
            'message' => BankVerification::text('Kod pochtaga yuborildi.', 'Код отправлен на почту.', 'The code has been sent.'),
            'resend_after' => config('jobflow.login_code.resend_seconds'),
            'ttl_minutes' => config('jobflow.login_code.ttl_minutes'),
        ]);
    }

    /** Войти по коду. Новой почте нужен full_name — без него 422 с code: name_required (код не тратится) */
    public function verifyCode(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'code' => ['required', 'string', 'max:12'],
            'full_name' => ['nullable', 'string', 'min:2', 'max:150'],
            'locale' => ['nullable', 'in:uz,ru,en'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'code.*' => BankVerification::text('Kodni kiriting.', 'Введите код.', 'Enter the code.'),
            'full_name.*' => BankVerification::text('Ismingizni kiriting.', 'Укажите имя.', 'Enter your name.'),
        ]);

        [$user, $created] = $this->codes->verify(
            $request->input('email'),
            $request->input('code'),
            $request->input('full_name'),
            $request->input('locale'),
        );
        abort_if($user->is_blocked, 403, BankVerification::text('Akkaunt bloklangan. Qoʻllab-quvvatlash xizmatiga yozing.', 'Аккаунт заблокирован. Напишите в поддержку.', 'Account is blocked. Contact support.'));
        $user->forceFill(['last_login_at' => now()])->save();

        return $this->tokenResponse($user, $request->input('device_name', 'api'), $created ? 201 : 200, $created);
    }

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

        // Сотрудники банков входят только по коду на корпоративную почту
        if ($user?->isBankStaff()) {
            return $this->useCode();
        }

        if (! $user || ! $user->password || ! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => BankVerification::text('Pochta yoki parol notoʻgʻri.', 'Неверная почта или пароль.', 'Wrong email or password.')]);
        }
        abort_if($user->is_blocked, 403, BankVerification::text('Akkaunt bloklangan. Qoʻllab-quvvatlash xizmatiga yozing.', 'Аккаунт заблокирован. Напишите в поддержку.', 'Account is blocked. Contact support.'));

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

    private function tokenResponse(User $user, string $device, int $status = 200, bool $isNew = false): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken($device)->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->load('companies', 'candidateProfile')),
            'is_new' => $isNew,
        ], $status);
    }

    /** Ответ на попытку войти паролем или соцсетью от сотрудника банка */
    public static function useCode(): JsonResponse
    {
        $message = BankVerification::text(
            'Bank xodimlari faqat korporativ pochtaga keladigan kod orqali kiradi.',
            'Сотрудники банков входят только по коду на корпоративную почту.',
            'Bank staff sign in only with a code sent to their work email.',
        );

        return response()->json(['message' => $message, 'code' => 'use_code', 'errors' => ['email' => [$message]]], 422);
    }

    /** Письмо со ссылкой на смену пароля. Ответ одинаковый для любой почты — чтобы не раскрывать, кто зарегистрирован. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // Сотрудникам банков пароль не нужен — ссылку не шлём (ответ тот же, чтобы не раскрывать почту)
        $user = User::where('email', mb_strtolower($request->input('email')))->first();
        if (! $user?->isBankStaff()) {
            Password::sendResetLink(['email' => mb_strtolower($request->input('email'))]);
        }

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
                if ($user->isBankStaff()) {
                    throw ValidationException::withMessages(['email' => ['Сотрудники банков входят только по коду на корпоративную почту.']]);
                }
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
