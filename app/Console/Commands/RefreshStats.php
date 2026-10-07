<?php

namespace App\Console\Commands;

use App\Services\OfferIndexer;
use App\Services\OfferSearch;
use Illuminate\Console\Command;

class RefreshStats extends Command
{
    protected $signature = 'stats:refresh';

    protected $description = 'Обновить счётчики категорий и регионов (материализованные представления)';

    public function handle(OfferIndexer $indexer, OfferSearch $search): int
    {
        $indexer->refreshCounters();

        // Счётчики сбросили кэш фасетов — тут же считаем их заново, чтобы
        // холодная выборка по 200 тысячам вакансий не досталась посетителю
        foreach (config('jobflow.locales') as $locale) {
            app()->setLocale($locale);
            $search->facets([]);
        }

        $this->info('Counters refreshed, facets warmed.');

        return self::SUCCESS;
    }
}
