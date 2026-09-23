<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use Illuminate\Notifications\Notification;

class ApplicationStatusChanged extends Notification
{
    public function __construct(
        private readonly Application $application,
        private readonly ApplicationStatus $from,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'application.status_changed';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'offer_id' => $this->application->offer->public_id,
            'offer_title' => $this->application->offer->title,
            'company' => $this->application->offer->company->name,
            'from' => $this->from->value,
            'to' => $this->application->status->value,
        ];
    }
}
