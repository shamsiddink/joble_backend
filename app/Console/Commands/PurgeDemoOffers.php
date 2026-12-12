<?php

namespace App\Console\Commands;

use App\Services\OfferIndexer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Удаляет выдуманные вакансии (DemoSeeder, offers:stress), чтобы в ленте остались только настоящие.
 *
 *   php artisan jobflow:purge-demo          — все вакансии, кроме набора реальных (database/data/bank-vacancies.json)
 *   php artisan jobflow:purge-demo --all    — вообще все вакансии (чистый старт)
 *
 * Пользователи, банки и компании остаются. Отклики удаляются явно (у них нет каскада по вакансии),
 * локации, зарплаты, навыки, закладки, статистика и чаты — каскадом вместе с вакансией.
 */
class PurgeDemoOffers extends Command
{
    protected $signature = 'jobflow:purge-demo
        {--all : Удалить все вакансии, в том числе реальные из bank-vacancies.json}
        {--force : Не спрашивать подтверждение}';

    protected $description = 'Удалить демо-вакансии (или все вакансии) из базы';

    public function handle(OfferIndexer $indexer): int
    {
        $offers = DB::table('offers');

        if (! $this->option('all')) {
            $offers->whereNotIn('slug', $this->realSlugs());
        }

        $offerIds = $offers->pluck('id');

        if ($offerIds->isEmpty()) {
            $this->info('Удалять нечего.');

            return self::SUCCESS;
        }

        $what = $this->option('all') ? 'ВСЕ вакансии' : 'демо-вакансии';
        $this->line("Будут удалены {$what}: {$offerIds->count()} шт.");
        if (! $this->option('force') && ! $this->confirm('Продолжить?', false)) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($offerIds) {
            foreach ($offerIds->chunk(1000) as $chunk) {
                DB::table('applications')->whereIn('offer_id', $chunk)->delete();
                DB::table('offers')->whereIn('id', $chunk)->delete();
            }
        });

        $indexer->refreshCounters();
        // Лента, карта и карточки вакансий закэшированы — сбрасываем и прогреваем заново
        $this->call('cache:warm', ['--fresh' => true]);

        $this->info("Удалено вакансий: {$offerIds->count()}.");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function realSlugs(): array
    {
        $path = database_path('data/bank-vacancies.json');
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return array_column($data['offers'] ?? [], 'slug');
    }
}
