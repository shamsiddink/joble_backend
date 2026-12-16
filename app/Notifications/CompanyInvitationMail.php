<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Приглашение в команду банка: ссылка, по которой человек входит или создаёт аккаунт.
 * Письмо на узбекском и русском, отправляется сразу, без очереди.
 * Локально (MAIL_MAILER=log) письмо со ссылкой пишется в storage/logs/laravel.log.
 */
class CompanyInvitationMail extends Notification
{
    public function __construct(
        private readonly string $url,
        private readonly string $companyName,
        private readonly string $roleUz,
        private readonly string $roleRu,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = config('jobflow.team.invitation_ttl_days');
        $brand = config('app.name');

        return (new MailMessage)
            ->subject("{$brand}: «{$this->companyName}» jamoasiga taklif / приглашение в команду банка")
            ->greeting('Assalomu alaykum!')
            ->line("Sizni {$brand} platformasida «{$this->companyName}» jamoasiga taklif qilishdi ({$this->roleUz}).")
            ->line("Вас пригласили в команду банка «{$this->companyName}» на {$brand} ({$this->roleRu}).")
            ->action('Qabul qilish / Принять приглашение', $this->url)
            ->line("Havola {$days} kun amal qiladi. / Ссылка действует {$days} дней.")
            ->line('Agar bu xat sizga xato kelgan boʻlsa, eʼtiborsiz qoldiring. / Если письмо пришло по ошибке — просто проигнорируйте его.');
    }
}
