<?php

namespace App\Http\Middleware;

use App\Support\BankVerification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Заблокированный пользователь не может пользоваться выданными ранее токенами. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->is_blocked, 403, BankVerification::text('Akkaunt bloklangan. Qoʻllab-quvvatlash xizmatiga yozing.', 'Аккаунт заблокирован. Напишите в поддержку.', 'Account is blocked. Contact support.'));

        return $next($request);
    }
}
