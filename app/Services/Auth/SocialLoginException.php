<?php

namespace App\Services\Auth;

use App\Support\BankVerification;
use RuntimeException;

/**
 * Вход через соцсеть не удался. reason уходит на сайт (?error=…) и в ответ API:
 * state — ссылка устарела, denied — человек отменил вход, provider — провайдер не ответил,
 * signature / expired — данные Telegram не прошли проверку, use_code — сотрудник банка, blocked — аккаунт заблокирован.
 */
class SocialLoginException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $return = '/')
    {
        parent::__construct($this->text());
    }

    public function text(): string
    {
        return match ($this->reason) {
            'use_code' => BankVerification::text(
                'Bank xodimlari faqat korporativ pochtaga keladigan kod orqali kiradi.',
                'Сотрудники банков входят только по коду на корпоративную почту.',
                'Bank staff sign in only with a code sent to their work email.',
            ),
            'blocked' => BankVerification::text('Akkaunt bloklangan.', 'Аккаунт заблокирован.', 'The account is blocked.'),
            'denied' => BankVerification::text('Kirish bekor qilindi.', 'Вход отменён.', 'Sign-in was cancelled.'),
            'disabled' => BankVerification::text('Bu usul hozircha ulanmagan.', 'Этот способ входа пока не подключён.', 'This sign-in method is not set up yet.'),
            'state', 'ticket', 'expired' => BankVerification::text(
                'Havola eskirgan. Qaytadan kiring.',
                'Ссылка устарела. Попробуйте войти ещё раз.',
                'The link has expired. Please sign in again.',
            ),
            default => BankVerification::text(
                'Kirib boʻlmadi. Birozdan soʻng qayta urinib koʻring.',
                'Не получилось войти. Попробуйте ещё раз чуть позже.',
                'Could not sign in. Please try again a bit later.',
            ),
        };
    }
}
