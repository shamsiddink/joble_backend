<?php

namespace App\Http\Middleware;

use App\Support\BankVerification;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Данные кандидатов (база резюме, отклики, переписка) — только сотрудникам подтверждённого банка.
 * Одной регистрации на площадке и даже членства в неподтверждённой компании недостаточно.
 * Код ответа помогает фронтенду показать нужный экран:
 *   no_bank           — пользователь не состоит ни в одном банке (нужно приглашение);
 *   bank_not_verified — банк есть, но ещё не подтверждён.
 */
class EnsureVerifiedEmployer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->is_admin || $user?->isVerifiedEmployer()) {
            return $next($request);
        }

        return response()->json([
            'message' => self::message(),
            'code' => $user?->companies()->exists() ? 'bank_not_verified' : 'no_bank',
        ], 403);
    }

    public static function message(): string
    {
        return BankVerification::text(
            'Bu boʻlim faqat tasdiqlangan bank xodimlari uchun.',
            'Раздел доступен только сотрудникам подтверждённого банка.',
            'This section is available only to staff of a verified bank.',
        );
    }
}
