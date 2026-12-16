<?php

namespace App\Services\Auth;

use App\Models\LoginCode;
use App\Models\User;
use App\Models\VerifiedEmailDomain;
use App\Notifications\LoginCodeMail;
use App\Support\BankVerification;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Вход по шестизначному коду на почту.
 *  - сотрудники банков входят только так;
 *  - соискатели — по желанию вместо пароля; если аккаунта ещё нет, он создаётся (нужно только имя).
 * Код живёт config('jobflow.login_code.ttl_minutes') минут, даёт 5 попыток, отправляется не чаще раза в минуту.
 * Ответы одинаковые для любой почты — по ним нельзя узнать, кто зарегистрирован.
 */
class EmailCodeLogin
{
    /**
     * Как входить с этой почтой: «code» — сотрудник банка или почта на домене банка, «password» — остальные.
     * Почту соискателя не раскрываем: для неизвестной почты ответ тот же, что для существующей.
     */
    public function method(string $email): string
    {
        $email = self::normalize($email);
        $user = User::where('email', $email)->first();

        if ($user?->isBankStaff()) {
            return 'code';
        }

        $domain = substr(strrchr($email, '@') ?: '', 1);

        return $domain !== '' && VerifiedEmailDomain::where('domain', $domain)->exists() ? 'code' : 'password';
    }

    /** Отправить код. Прежние неиспользованные коды этой почты перестают действовать. */
    public function send(string $email, ?string $ip = null): void
    {
        $email = self::normalize($email);
        $config = config('jobflow.login_code');

        $last = LoginCode::where('email', $email)->latest('id')->first();
        if ($last && $last->created_at->gt(now()->subSeconds($config['resend_seconds']))) {
            $wait = $config['resend_seconds'] - (int) $last->created_at->diffInSeconds(now());
            $this->tooMany(max(1, $wait), BankVerification::text(
                "Kod yaqinda yuborildi. {$wait} soniyadan keyin qayta yuborish mumkin.",
                "Код уже отправлен. Повторно — через {$wait} с.",
                "A code was just sent. You can resend in {$wait} s.",
            ));
        }
        if (LoginCode::where('email', $email)->where('created_at', '>', now()->subHour())->count() >= $config['per_hour']) {
            $this->tooMany(3600, BankVerification::text(
                'Bir soatda juda koʻp kod soʻraldi. Keyinroq urinib koʻring.',
                'Слишком много кодов за час. Попробуйте позже.',
                'Too many codes in an hour. Please try later.',
            ));
        }

        $code = (string) random_int(100000, 999999);

        DB::transaction(function () use ($email, $code, $ip, $config) {
            LoginCode::where('email', $email)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            LoginCode::create([
                'email' => $email,
                'code_hash' => self::hash($email, $code),
                'expires_at' => now()->addMinutes($config['ttl_minutes']),
                'ip' => $ip,
            ]);
        });

        Notification::route('mail', $email)->notify(new LoginCodeMail($code));
    }

    /**
     * Проверить код и вернуть пользователя. Новой почте нужен full_name: без него — 422 name_required,
     * при этом код не тратится и попытка не считается.
     *
     * @return array{0: User, 1: bool} пользователь и «аккаунт только что создан»
     */
    public function verify(string $email, string $code, ?string $fullName = null, ?string $locale = null): array
    {
        $email = self::normalize($email);
        $entry = LoginCode::where('email', $email)->whereNull('consumed_at')->latest('id')->first();

        if (! $entry || $entry->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => [BankVerification::text(
                'Kod eskirgan. Yangisini soʻrang.',
                'Код устарел. Запросите новый.',
                'The code has expired. Request a new one.',
            )]]);
        }

        if (! hash_equals($entry->code_hash, self::hash($email, preg_replace('/\D/', '', $code)))) {
            $entry->increment('attempts');
            if ($entry->attempts >= config('jobflow.login_code.max_attempts')) {
                $entry->forceFill(['consumed_at' => now()])->save();
                throw ValidationException::withMessages(['code' => [BankVerification::text(
                    'Urinishlar tugadi. Yangi kod soʻrang.',
                    'Попытки закончились. Запросите новый код.',
                    'No attempts left. Request a new code.',
                )]]);
            }
            throw ValidationException::withMessages(['code' => [BankVerification::text(
                'Kod notoʻgʻri.',
                'Неверный код.',
                'Wrong code.',
            )]]);
        }

        $user = User::where('email', $email)->first();
        if (! $user && blank($fullName)) {
            throw new HttpResponseException(response()->json([
                'message' => BankVerification::text('Ismingizni kiriting.', 'Как к вам обращаться? Укажите имя.', 'What should we call you? Enter your name.'),
                'code' => 'name_required',
                'errors' => ['full_name' => [BankVerification::text('Ismingizni kiriting.', 'Укажите имя.', 'Enter your name.')]],
            ], 422));
        }

        return DB::transaction(function () use ($entry, $user, $email, $fullName, $locale) {
            $entry->forceFill(['consumed_at' => now()])->save();
            $created = false;

            if (! $user) {
                $user = User::create([
                    'email' => $email,
                    'full_name' => trim((string) $fullName),
                    'locale' => in_array($locale, ['uz', 'ru', 'en'], true) ? $locale : app()->getLocale(),
                ])->refresh();
                $created = true;
            }
            // Код пришёл на почту — значит, она подтверждена
            if (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return [$user, $created];
        });
    }

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** Код храним хешем, привязанным к почте и ключу приложения */
    private static function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, (string) config('app.key'));
    }

    private function tooMany(int $retryAfter, string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, 'retry_after' => $retryAfter], 429, ['Retry-After' => $retryAfter]));
    }
}
