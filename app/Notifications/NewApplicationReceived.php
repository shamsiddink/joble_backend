<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Notifications\Notification;

class NewApplicationReceived extends Notification
{
    public function __construct(private readonly Application $application) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'application.received';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'offer_id' => $this->application->offer->public_id,
            'offer_title' => $this->application->offer->title,
            'candidate' => $this->application->full_name,
        ];
    }
}
