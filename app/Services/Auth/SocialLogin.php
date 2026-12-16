<?php

namespace App\Services\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Jwt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Вход соискателей через Google, GitHub, Apple ID и Telegram — без сторонних пакетов (сборка офлайн).
 *
 * Google, GitHub, Apple: /auth/social/{provider}/redirect → провайдер → /auth/social/{provider}/callback →
 * сайт /auth/social?ticket=… → POST /auth/social/exchange → токен. Токен в адрес страницы не попадает:
 * в адресе только одноразовый билет на минуту.
 * Telegram: виджет на сайте отдаёт подписанные данные → POST /auth/social/telegram → токен.
 *
 * К существующему аккаунту привязываем только по почте, которую подтвердил сам провайдер.
 * Сотрудникам банков вход через соцсети закрыт — только код на корпоративную почту.
 */
class SocialLogin
{
    private const STATE_TTL = 600;

    private const TICKET_TTL = 60;

    /** Какие провайдеры настроены (ключи заданы в .env) */
    public function enabled(): array
    {
        return array_values(array_filter(SocialAccount::PROVIDERS, fn (string $provider) => $this->isEnabled($provider)));
    }

    public function isEnabled(string $provider): bool
    {
        $config = config("services.{$provider}");

        return match ($provider) {
            'google', 'github' => filled($config['client_id'] ?? null) && filled($config['client_secret'] ?? null),
            'apple' => filled($config['client_id'] ?? null) && filled($config['team_id'] ?? null) && filled($config['key_id'] ?? null) && filled($this->applePrivateKey()),
            'telegram' => filled($config['bot_token'] ?? null) && filled($config['bot_username'] ?? null),
            default => false,
        };
    }

    /** Адрес провайдера для входа. $return — куда вернуть на сайте после входа (только путь вида /…) */
    public function redirectUrl(string $provider, ?string $return): string
    {
        $state = Str::random(48);
        Cache::put("social:state:{$state}", ['provider' => $provider, 'return' => self::safeReturn($return)], self::STATE_TTL);
        $config = config("services.{$provider}");
        $redirect = $this->callbackUrl($provider);

        return match ($provider) {
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
                'client_id' => $config['client_id'],
                'redirect_uri' => $redirect,
                'response_type' => 'code',
                'scope' => 'openid email profile',
                'state' => $state,
                'prompt' => 'select_account',
            ]),
            'github' => 'https://github.com/login/oauth/authorize?'.http_build_query([
                'client_id' => $config['client_id'],
                'redirect_uri' => $redirect,
                'scope' => 'read:user user:email',
                'state' => $state,
                'allow_signup' => 'true',
            ]),
            // Apple присылает ответ POST-формой: так он отдаёт имя (только при первом входе)
            'apple' => 'https://appleid.apple.com/auth/authorize?'.http_build_query([
                'client_id' => $config['client_id'],
                'redirect_uri' => $redirect,
                'response_type' => 'code',
                'response_mode' => 'form_post',
                'scope' => 'name email',
                'state' => $state,
            ], '', '&', PHP_QUERY_RFC3986),
            default => throw new RuntimeException('Unsupported provider.'),
        };
    }

    /**
     * Ответ провайдера → профиль: id, email (если подтверждён провайдером), name.
     *
     * @return array{0: array{id: string, email: ?string, name: ?string}, 1: string} профиль и путь возврата на сайте
     */
    public function handleCallback(string $provider, Request $request): array
    {
        $state = Cache::pull('social:state:'.(string) $request->input('state'));
        if (! $state || $state['provider'] !== $provider) {
            throw new SocialLoginException('state');
        }
        if ($request->filled('error')) {
            throw new SocialLoginException('denied', $state['return']);
        }
        $code = (string) $request->input('code');
        if ($code === '') {
            throw new SocialLoginException('provider', $state['return']);
        }

        try {
            $profile = match ($provider) {
                'google' => $this->google($code),
                'github' => $this->github($code),
                'apple' => $this->apple($code, (string) $request->input('user')),
            };
        } catch (SocialLoginException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw new SocialLoginException('provider', $state['return']);
        }

        return [$profile, $state['return']];
    }

    /**
     * Данные виджета Telegram: подпись — HMAC-SHA256 от строки полей ключом sha256(токен бота).
     *
     * @return array{id: string, email: null, name: ?string}
     */
    public function telegram(array $data): array
    {
        $hash = (string) ($data['hash'] ?? '');
        $fields = collect($data)->except('hash')->filter(fn ($value) => $value !== null && $value !== '')->map(fn ($value) => (string) $value)->sortKeys();
        $check = $fields->map(fn (string $value, string $key) => "{$key}={$value}")->implode("\n");
        $expected = hash_hmac('sha256', $check, hash('sha256', (string) config('services.telegram.bot_token'), true));

        if ($hash === '' || ! hash_equals($expected, $hash)) {
            throw new SocialLoginException('signature');
        }
        // Подписанные данные не старше суток — иначе их можно переиграть
        if ((int) ($data['auth_date'] ?? 0) < now()->subDay()->timestamp) {
            throw new SocialLoginException('expired');
        }

        $name = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')) ?: ($data['username'] ?? null);

        return ['id' => (string) $data['id'], 'email' => null, 'name' => $name];
    }

    /**
     * Найти или создать аккаунт и привязать к нему соцсеть.
     *
     * @return array{0: User, 1: bool} пользователь и «аккаунт только что создан»
     */
    public function resolveUser(string $provider, array $profile, string $locale): array
    {
        $email = $profile['email'] ? mb_strtolower($profile['email']) : null;

        [$user, $created] = DB::transaction(function () use ($provider, $profile, $email, $locale) {
            $link = SocialAccount::where('provider', $provider)->where('provider_user_id', $profile['id'])->first();
            if ($link?->user) {
                return [$link->user, false];
            }
            $link?->delete();

            // Почта подтверждена провайдером — это тот же человек, что и наш аккаунт с этой почтой
            $user = $email ? User::where('email', $email)->first() : null;
            $created = false;

            if ($user?->isBankStaff()) {
                throw new SocialLoginException('use_code');
            }

            if (! $user) {
                $user = User::create([
                    'email' => $email,
                    'full_name' => Str::limit(trim((string) ($profile['name'] ?: ($email ? Str::before($email, '@') : 'Telegram'))), 150, ''),
                    'locale' => in_array($locale, ['uz', 'ru', 'en'], true) ? $locale : 'uz',
                ])->refresh();
                $created = true;
            }
            if ($email && ! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            SocialAccount::create([
                'user_id' => $user->id,
                'provider' => $provider,
                'provider_user_id' => $profile['id'],
                'email' => $email,
                'name' => $profile['name'] ? Str::limit($profile['name'], 150, '') : null,
            ]);

            return [$user, $created];
        });

        if ($user->isBankStaff()) {
            throw new SocialLoginException('use_code');
        }
        if ($user->is_blocked) {
            throw new SocialLoginException('blocked');
        }

        return [$user, $created];
    }

    /** Одноразовый билет для сайта: меняется на токен один раз и в течение минуты */
    public function issueTicket(User $user, bool $created): string
    {
        $ticket = Str::random(64);
        Cache::put("social:ticket:{$ticket}", ['user_id' => $user->id, 'created' => $created], self::TICKET_TTL);

        return $ticket;
    }

    /** @return array{0: User, 1: bool}|null */
    public function redeemTicket(string $ticket): ?array
    {
        $data = strlen($ticket) === 64 ? Cache::pull("social:ticket:{$ticket}") : null;
        $user = $data ? User::find($data['user_id']) : null;

        return $user ? [$user, (bool) $data['created']] : null;
    }

    /** Куда вернуть на сайт: ?ticket=… при успехе или ?error=… */
    public function siteUrl(array $query, string $return = '/'): string
    {
        return rtrim((string) config('jobflow.site_url'), '/').'/auth/social?'.http_build_query([...$query, 'return' => self::safeReturn($return)]);
    }

    public function callbackUrl(string $provider): string
    {
        return config("services.{$provider}.redirect") ?: route('auth.social.callback', $provider);
    }

    /** Только путь на нашем сайте: «/vacancies?x=1», не «//evil.com» и не «https://…» */
    public static function safeReturn(?string $return): string
    {
        $return = (string) $return;

        return str_starts_with($return, '/') && ! str_starts_with($return, '//') && ! str_contains($return, '\\') && strlen($return) <= 500 ? $return : '/';
    }

    // ---------- Провайдеры ----------

    private function google(string $code): array
    {
        $config = config('services.google');
        $token = Http::asForm()->acceptJson()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $this->callbackUrl('google'),
            'grant_type' => 'authorization_code',
        ])->throw()->json('access_token');

        $info = Http::withToken((string) $token)->acceptJson()->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        $verified = filter_var($info['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return ['id' => (string) $info['sub'], 'email' => $verified ? ($info['email'] ?? null) : null, 'name' => $info['name'] ?? null];
    }

    private function github(string $code): array
    {
        $config = config('services.github');
        $token = Http::asForm()->acceptJson()->timeout(15)->post('https://github.com/login/oauth/access_token', [
            'code' => $code,
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $this->callbackUrl('github'),
        ])->throw()->json('access_token');
        if (! $token) {
            throw new RuntimeException('GitHub did not return an access token.');
        }

        $api = Http::withToken((string) $token)->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => config('app.name')])->timeout(15);
        $user = $api->get('https://api.github.com/user')->throw()->json();
        // Основная и подтверждённая почта — из списка почт (в профиле её может не быть)
        $email = collect($api->get('https://api.github.com/user/emails')->throw()->json())
            ->first(fn (array $item) => ($item['primary'] ?? false) && ($item['verified'] ?? false))['email'] ?? null;

        return ['id' => (string) $user['id'], 'email' => $email, 'name' => ($user['name'] ?? null) ?: ($user['login'] ?? null)];
    }

    private function apple(string $code, string $userJson): array
    {
        $config = config('services.apple');
        $idToken = Http::asForm()->acceptJson()->timeout(15)->post('https://appleid.apple.com/auth/token', [
            'client_id' => $config['client_id'],
            'client_secret' => $this->appleClientSecret(),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->callbackUrl('apple'),
        ])->throw()->json('id_token');

        $jwks = Cache::remember('social:apple:jwks', 86400, fn () => Http::acceptJson()->timeout(15)->get('https://appleid.apple.com/auth/keys')->throw()->json());
        $claims = Jwt::verifyRs256((string) $idToken, $jwks);
        if (($claims['iss'] ?? null) !== 'https://appleid.apple.com' || ($claims['aud'] ?? null) !== $config['client_id'] || ($claims['exp'] ?? 0) < time()) {
            throw new RuntimeException('Apple id_token claims are invalid.');
        }

        // Имя Apple присылает только при первом входе — в поле user формы ответа
        $name = data_get(json_decode($userJson, true) ?: [], 'name');
        $fullName = $name ? trim(($name['firstName'] ?? '').' '.($name['lastName'] ?? '')) : null;
        $verified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return ['id' => (string) $claims['sub'], 'email' => $verified ? ($claims['email'] ?? null) : null, 'name' => $fullName ?: null];
    }

    /** client_secret для Apple — JWT, подписанный ключом .p8 из кабинета Apple Developer (ES256) */
    private function appleClientSecret(): string
    {
        $config = config('services.apple');

        return Jwt::encode(
            ['alg' => 'ES256', 'kid' => $config['key_id']],
            ['iss' => $config['team_id'], 'iat' => time(), 'exp' => time() + 3600, 'aud' => 'https://appleid.apple.com', 'sub' => $config['client_id']],
            $this->applePrivateKey(),
        );
    }

    /** Ключ .p8: содержимым в APPLE_PRIVATE_KEY (переводы строк можно как \n) или путём к файлу в APPLE_PRIVATE_KEY_PATH */
    private function applePrivateKey(): ?string
    {
        $key = config('services.apple.private_key');
        if (filled($key)) {
            return str_replace('\n', "\n", (string) $key);
        }
        $path = config('services.apple.private_key_path');

        return filled($path) && is_readable($path) ? (string) file_get_contents($path) : null;
    }
}
