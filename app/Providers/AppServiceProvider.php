<?php

namespace App\Providers;

use App\Services\CurrencyConverter;
use App\Observers\CacheInvalidationObserver;
use Illuminate\Auth\Notifications\ResetPassword;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Один набор курсов на запрос
        $this->app->scoped(CurrencyConverter::class);
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Ссылка из письма открывает страницу фронтенда, а не бэкенда
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('jobflow.site_url'), '/')
            ."/reset-password?token={$token}&email=".urlencode($user->email));

        // Кэш ответов сбрасывается сам при изменении этих моделей
        foreach ([
            \App\Models\Offer::class,
            \App\Models\Company::class,
            \App\Models\Bank::class,
            \App\Models\Category::class,
            \App\Models\Skill::class,
            \App\Models\Region::class,
            \App\Models\City::class,
            \App\Models\EmploymentType::class,
            \App\Models\PricingPlan::class,
        ] as $model) {
            $model::observe(CacheInvalidationObserver::class);
        }

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        // Вход по коду и через соцсети: весь офис банка часто выходит в интернет с одного IP,
        // поэтому лимит на IP шире, а на одну почту — свой (код ещё ограничен попытками и частотой отправки)
        RateLimiter::for('auth-code', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(10)->by('email:'.mb_strtolower((string) $request->input('email'))),
        ]);
        RateLimiter::for('apply', fn (Request $request) => Limit::perHour(30)->by($request->user()?->id ?: $request->ip()));
    }
}
