<?php

namespace App\Console\Commands;

use App\Services\OfferIndexer;
use Illuminate\Console\Command;

class RefreshStats extends Command
{
    protected $signature = 'stats:refresh';

    protected $description = 'Обновить счётчики категорий и регионов (материализованные представления)';

    public function handle(OfferIndexer $indexer): int
    {
        $indexer->refreshCounters();
        $this->info('Counters refreshed.');

        return self::SUCCESS;
    }
}
