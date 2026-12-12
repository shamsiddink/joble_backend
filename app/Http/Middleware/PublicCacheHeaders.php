<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Заголовки кэша для публичных GET: ETag и s-maxage, чтобы nginx или CDN
 * отдавали ответ сами, а повторный запрос клиента закрывался как 304.
 * Для авторизованных ответ приватный — в нём есть отметки «в закладках».
 */
class PublicCacheHeaders
{
    public function handle(Request $request, Closure $next, int $seconds = 60): Response
    {
        $response = $next($request);

        // Поток (SSE) отдаётся по кускам: ETag и 304 его ломают
        if ($response instanceof StreamedResponse
            || ! $request->isMethodCacheable()
            || $response->getStatusCode() !== 200) {
            return $response;
        }

        // Токен Sanctum приходит в заголовке, а guard по умолчанию — web: проверяем оба,
        // иначе личный ответ (мой отклик, открытый контакт рекрутера) уйдёт в общий кэш nginx/CDN
        if ($request->user() || $request->bearerToken() !== null) {
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }

        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->headers->set(
            'Cache-Control',
            "public, max-age=0, s-maxage={$seconds}, stale-while-revalidate=".($seconds * 5),
        );
        $response->setVary(['Accept-Language', 'Accept-Encoding'], false);

        // Если у клиента такой же ETag — отдаём 304 без тела
        $response->isNotModified($request);

        return $response;
    }
}
