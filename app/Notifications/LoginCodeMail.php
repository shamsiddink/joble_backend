<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Код входа на почту: только код, без ссылки. Защитные шлюзы банковской почты сами открывают ссылки
 * из писем, и одноразовая ссылка сгорела бы раньше, чем HR по ней нажмёт; код такого не боится.
 * Письмо на узбекском и русском; локально (MAIL_MAILER=log) пишется в storage/logs/laravel.log.
 */
class LoginCodeMail extends Notification
{
    public function __construct(private readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = config('jobflow.login_code.ttl_minutes');
        $brand = config('app.name');

        return (new MailMessage)
            ->subject("{$this->code} — {$brand} kirish kodi / код входа")
            ->greeting('Assalomu alaykum!')
            ->line("{$brand} ga kirish kodi / Код для входа в {$brand}:")
            ->line("**{$this->code}**")
            ->line("Kod {$minutes} daqiqa amal qiladi. / Код действует {$minutes} минут.")
            ->line('Kodni hech kimga aytmang — xodimlarimiz uni hech qachon soʻramaydi. / Никому не сообщайте код — сотрудники площадки никогда его не спрашивают.')
            ->line('Agar siz kirmoqchi boʻlmagan boʻlsangiz, xatni eʼtiborsiz qoldiring. / Если вы не входили — просто проигнорируйте письмо.');
    }
}
