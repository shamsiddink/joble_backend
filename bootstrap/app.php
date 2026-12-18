<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\PublicCacheHeaders;
use App\Http\Middleware\TokenFromQuery;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureVerifiedEmployer;
use App\Http\Middleware\SetLocaleFromHeader;
use App\Support\BankVerification;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // За обратным прокси (Caddy / nginx хоста) настоящий IP клиента и https приходят в X-Forwarded-*.
        // Без этого у всех пользователей один IP — IP прокси, и лимиты на вход и отклики становятся общими.
        // TRUSTED_PROXIES=* — доверять сети контейнеров (nginx не открыт наружу), или список адресов через запятую.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        $middleware->api(prepend: [SetLocaleFromHeader::class]);
        // Гостя админки уводим на её собственную форму входа
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));

        $middleware->alias(['admin' => EnsureUserIsAdmin::class, 'active' => EnsureUserIsActive::class, 'tenant' => ResolveTenant::class,
            'public-cache' => PublicCacheHeaders::class,
            'token-query' => TokenFromQuery::class,
            'bank' => EnsureVerifiedEmployer::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Всё под /api отдаём только в JSON (включая 404, 401, 403, 422)
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Лимит запросов: понятный текст на языке пользователя вместо «Too Many Attempts.»
        $exceptions->render(fn (ThrottleRequestsException $exception, Request $request) => $request->is('api/*')
            ? response()->json([
                'message' => BankVerification::text(
                    'Urinishlar juda koʻp. Birozdan keyin qayta urining.',
                    'Слишком много попыток. Попробуйте чуть позже.',
                    'Too many attempts. Please try again a little later.',
                ),
                'retry_after' => (int) ($exception->getHeaders()['Retry-After'] ?? 60),
            ], 429, $exception->getHeaders())
            : null);
    })
    ->booted(function (): void {
        // /up отвечает 200 только при живой базе — по нему деплой решает, откатываться ли
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));
    })
    ->create();
