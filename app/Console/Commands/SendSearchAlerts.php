<?php

namespace App\Console\Commands;

use App\Enums\AlertFrequency;
use App\Models\SavedSearch;
use App\Notifications\SavedSearchMatches;
use App\Services\OfferSearch;
use Illuminate\Console\Command;

/**
 * Подписки на поиск: новые вакансии с момента последней отправки → уведомление пользователю.
 */
class SendSearchAlerts extends Command
{
    protected $signature = 'alerts:send {frequency : instant | daily | weekly}';

    protected $description = 'Разослать уведомления по сохранённым поискам';

    public function handle(OfferSearch $search): int
    {
        $frequency = AlertFrequency::tryFrom($this->argument('frequency'));
        if (! $frequency) {
            $this->error('Frequency must be one of: '.implode(', ', AlertFrequency::values()));

            return self::INVALID;
        }

        $sent = 0;
        SavedSearch::query()
            ->with('user')
            ->where('is_active', true)
            ->where('frequency', $frequency)
            ->chunkById(200, function ($searches) use ($search, &$sent) {
                foreach ($searches as $saved) {
                    $since = $saved->last_sent_at ?? $saved->created_at;
                    $query = $search->query($saved->filters ?? [])->where('offers.published_at', '>', $since);

                    $count = (clone $query)->count();
                    if ($count > 0 && $saved->user) {
                        $sample = $query->with('company')->latest('published_at')->limit(5)->get()
                            ->map(fn ($o) => ['id' => $o->public_id, 'title' => $o->title, 'company' => $o->company->name])
                            ->all();
                        $saved->user->notify(new SavedSearchMatches($saved, $count, $sample));
                        $sent++;
                    }
                    $saved->forceFill(['last_sent_at' => now()])->save();
                }
            });

        $this->info("Alerts sent: {$sent}");

        return self::SUCCESS;
    }
}
