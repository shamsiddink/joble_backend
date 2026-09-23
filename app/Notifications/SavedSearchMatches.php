<?php

namespace App\Notifications;

use App\Models\SavedSearch;
use Illuminate\Notifications\Notification;

class SavedSearchMatches extends Notification
{
    /** @param list<array{id: string, title: string, company: string}> $sample */
    public function __construct(
        private readonly SavedSearch $search,
        private readonly int $count,
        private readonly array $sample,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'saved_search.matches';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'saved_search_id' => $this->search->id,
            'name' => $this->search->name,
            'filters' => $this->search->filters,
            'count' => $this->count,
            'offers' => $this->sample,
        ];
    }
}
