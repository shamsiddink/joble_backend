<?php

namespace App\Console\Commands;

use App\Models\Offer;
use App\Services\OfferSearch;
use App\Support\Cache\Cached;
use Illuminate\Console\Command;

/** Прогрев кэша: словари, банки и первая страница ленты — чтобы первый посетитель не ждал. */
class WarmCache extends Command
{
    protected $signature = 'cache:warm {--fresh : сначала сбросить кэш}';

    protected $description = 'Прогреть кэш словарей, банков, фасетов и первой страницы ленты';

    public function handle(OfferSearch $search): int
    {
        if ($this->option('fresh')) {
            Cached::flush(Cached::OFFERS, Cached::FACETS, Cached::MAP, Cached::DICTIONARIES, Cached::BANKS, Cached::COMPANIES);
            $this->line('Кэш сброшен');
        }

        // Ходим по публичным маршрутам как обычный гость — прогреваются те же ключи
        foreach (config('jobflow.locales') as $locale) {
            app()->setLocale($locale);

            $this->request("/api/v1/categories");
            $this->request("/api/v1/regions");
            $this->request("/api/v1/dictionaries");
            $this->request("/api/v1/banks");
            $this->request("/api/v1/companies");
            $this->request("/api/v1/offers?per_page=20");

            $search->facets([]);
            $search->mapPoints([], null, 600);
        }

        // Самые свежие вакансии — их открывают чаще всего
        Offer::query()->published()->latest('published_at')->limit(20)->pluck('public_id')
            ->each(fn (string $id) => $this->request("/api/v1/offers/{$id}"));

        $this->info('Кэш прогрет');

        return self::SUCCESS;
    }

    private function request(string $uri): void
    {
        $request = \Illuminate\Http\Request::create($uri, 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        app()->handle($request);
    }
}
