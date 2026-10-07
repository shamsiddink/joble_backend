<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * EventSource не умеет ставить заголовки, поэтому для потоков разрешаем
 * передать токен параметром ?token=… и подставляем его в Authorization.
 */
class TokenFromQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasHeader('Authorization') && $request->filled('token')) {
            $request->headers->set('Authorization', 'Bearer '.$request->query('token'));
        }

        return $next($request);
    }
}
