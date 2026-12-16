<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\SocialLogin;
use App\Services\Auth\SocialLoginException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Вход соискателей через Google, GitHub, Apple ID и Telegram (App\Services\Auth\SocialLogin) */
class SocialAuthController extends Controller
{
    public function __construct(private readonly SocialLogin $social) {}

    /** Какие кнопки показывать: только настроенные провайдеры. Для Telegram — имя бота для виджета */
    public function providers(): JsonResponse
    {
        $enabled = $this->social->enabled();

        return response()->json(['data' => [
            'providers' => $enabled,
            'telegram_bot' => in_array('telegram', $enabled, true) ? config('services.telegram.bot_username') : null,
            // Числовой id бота — первая часть токена до «:», он публичный (нужен Telegram.Login.auth на сайте)
            'telegram_bot_id' => in_array('telegram', $enabled, true) ? (int) strtok((string) config('services.telegram.bot_token'), ':') : null,
        ]]);
    }

    /** Кнопка «Войти через …» ведёт сюда: отправляем к провайдеру. ?return=/путь — куда вернуть на сайте */
    public function redirect(Request $request, string $provider): RedirectResponse
    {
        if (! $this->social->isEnabled($provider) || $provider === 'telegram') {
            return redirect()->away($this->social->siteUrl(['error' => 'disabled'], (string) $request->query('return')));
        }

        return redirect()->away($this->social->redirectUrl($provider, $request->query('return')));
    }

    /** Провайдер возвращает человека сюда (Apple — POST-формой). Дальше — на сайт с одноразовым билетом */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        try {
            [$profile, $return] = $this->social->handleCallback($provider, $request);
            [$user, $created] = $this->social->resolveUser($provider, $profile, (string) $request->getPreferredLanguage(['uz', 'ru', 'en']));
            $user->forceFill(['last_login_at' => now()])->save();

            return redirect()->away($this->social->siteUrl(['ticket' => $this->social->issueTicket($user, $created)], $return));
        } catch (SocialLoginException $exception) {
            return redirect()->away($this->social->siteUrl(['error' => $exception->reason], $exception->return));
        }
    }

    /** Сайт меняет одноразовый билет на токен */
    public function exchange(Request $request): JsonResponse
    {
        $request->validate(['ticket' => ['required', 'string', 'max:100'], 'device_name' => ['nullable', 'string', 'max:100']]);
        $result = $this->social->redeemTicket($request->input('ticket'));
        if (! $result) {
            return $this->failed(new SocialLoginException('ticket'));
        }
        [$user, $created] = $result;

        return $this->token($user, $created, $request->input('device_name', 'web'));
    }

    /** Виджет Telegram отдаёт подписанные данные — проверяем подпись и входим */
    public function telegram(Request $request): JsonResponse
    {
        abort_unless($this->social->isEnabled('telegram'), 404);
        $data = $request->validate([
            'id' => ['required', 'integer'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'photo_url' => ['nullable', 'string', 'max:1000'],
            'auth_date' => ['required', 'integer'],
            'hash' => ['required', 'string', 'size:64'],
            'locale' => ['nullable', Rule::in(['uz', 'ru', 'en'])],
        ]);

        try {
            $profile = $this->social->telegram(collect($data)->except('locale')->all());
            [$user, $created] = $this->social->resolveUser('telegram', $profile, $data['locale'] ?? 'uz');
        } catch (SocialLoginException $exception) {
            return $this->failed($exception);
        }
        $user->forceFill(['last_login_at' => now()])->save();

        return $this->token($user, $created, 'web');
    }

    private function token(User $user, bool $created, string $device): JsonResponse
    {
        return response()->json([
            'token' => $user->createToken($device)->plainTextToken,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->load('companies', 'candidateProfile')),
            'is_new' => $created,
        ], $created ? 201 : 200);
    }

    private function failed(SocialLoginException $exception): JsonResponse
    {
        $status = match ($exception->reason) {
            'use_code' => 422,
            'blocked' => 403,
            default => 401,
        };

        return response()->json(['message' => $exception->text(), 'code' => $exception->reason], $status);
    }
}
