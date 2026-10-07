<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Запись в колокольчик о сообщении или смене статуса отклика. */
class ChatEvent extends Notification
{
    public function __construct(
        private readonly string $title,
        private readonly string $body,
        private readonly array $data = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, ...$this->data];
    }

    public function databaseType(object $notifiable): string
    {
        return 'chat.event';
    }
}
