<?php

namespace App\Notifications;

use App\Models\Offer;
use Illuminate\Notifications\Notification;

class OfferModerated extends Notification
{
    public function __construct(private readonly Offer $offer) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'offer.moderated';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'offer_id' => $this->offer->public_id,
            'offer_title' => $this->offer->title,
            'status' => $this->offer->status->value,
            'reason' => $this->offer->rejection_reason,
        ];
    }
}
