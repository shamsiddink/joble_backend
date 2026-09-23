<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Заблокированный пользователь не может пользоваться выданными ранее токенами. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->is_blocked, 403, 'Account is blocked.');

        return $next($request);
    }
}
