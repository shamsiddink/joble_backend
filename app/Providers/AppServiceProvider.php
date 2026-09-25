<?php

namespace App\Providers;

use App\Services\CurrencyConverter;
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
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('apply', fn (Request $request) => Limit::perHour(30)->by($request->user()?->id ?: $request->ip()));
    }
}
