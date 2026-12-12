<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Код подтверждения банка на рабочую почту. Письмо на узбекском и русском.
 * Отправляется сразу, без очереди: работодатель ждёт код на экране.
 * Локально (MAIL_MAILER=log) письмо с кодом пишется в storage/logs/laravel.log.
 */
class CompanyVerificationCode extends Notification
{
    public function __construct(private readonly string $code, private readonly string $companyName) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('jobflow.verification.code_ttl_minutes');
        $brand = config('app.name');

        return (new MailMessage)
            ->subject("{$brand}: bankni tasdiqlash kodi / код подтверждения банка — {$this->code}")
            ->greeting('Assalomu alaykum!')
            ->line("«{$this->companyName}» bankini {$brand} da tasdiqlash kodi: **{$this->code}**. Kod {$minutes} daqiqa amal qiladi.")
            ->line("Код подтверждения банка «{$this->companyName}» на {$brand}: **{$this->code}**. Код действует {$minutes} минут.")
            ->line('Agar siz soʻramagan boʻlsangiz, xatni eʼtiborsiz qoldiring. / Если вы не запрашивали код — просто проигнорируйте письмо.');
    }
}
