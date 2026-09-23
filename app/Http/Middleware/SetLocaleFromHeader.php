<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Язык названий в справочниках (uz / ru / en) берём из Accept-Language или ?lang=.
 */
class SetLocaleFromHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('jobflow.locales');
        $locale = $request->query('lang')
            ?: ($request->headers->has('Accept-Language') ? $request->getPreferredLanguage($supported) : null);

        if (is_string($locale) && in_array($locale, $supported, true)) {
            app()->setLocale($locale);
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
