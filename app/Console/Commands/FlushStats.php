<?php

namespace App\Console\Commands;

use App\Services\OfferStats;
use Illuminate\Console\Command;

/** Сброс накопленных в Redis просмотров и кликов в offer_daily_stats. */
class FlushStats extends Command
{
    protected $signature = 'stats:flush';

    protected $description = 'Перенести счётчики просмотров из Redis в БД';

    public function handle(OfferStats $stats): int
    {
        $this->info("Записано счётчиков: {$stats->flush()}");

        return self::SUCCESS;
    }
}
