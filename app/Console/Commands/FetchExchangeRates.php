<?php

namespace App\Console\Commands;

use App\Models\Currency;
use App\Services\CurrencyConverter;
use App\Services\OfferIndexer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Курсы ЦБ Республики Узбекистан → exchange_rates, затем пересчёт salary_*_uzs у всех вакансий.
 * Ответ cbu.uz: [{"Ccy": "USD", "Rate": "12650.55", "Nominal": "1", "Date": "22.09.2026"}, ...]
 */
class FetchExchangeRates extends Command
{
    protected $signature = 'rates:fetch {--date= : Дата курса (Y-m-d), по умолчанию — текущий курс}';

    protected $description = 'Загрузить курсы ЦБ РУз и пересчитать нормализованные зарплаты';

    public function handle(CurrencyConverter $fx, OfferIndexer $indexer): int
    {
        $url = rtrim(config('jobflow.cbu_rates_url'), '/').'/';
        if ($date = $this->option('date')) {
            $url .= 'all/'.Carbon::parse($date)->toDateString().'/';
        }

        $response = Http::timeout(15)->retry(3, 2000)->acceptJson()->get($url);
        if ($response->failed() || ! is_array($response->json())) {
            $this->error("CBU request failed: HTTP {$response->status()}");

            return self::FAILURE;
        }

        $wanted = Currency::where('code', '!=', 'UZS')->pluck('code')->map(fn ($c) => trim($c))->all();
        $rows = collect($response->json())
            ->filter(fn ($r) => in_array($r['Ccy'] ?? null, $wanted, true))
            ->map(fn ($r) => [
                'currency_code' => $r['Ccy'],
                'rate_date' => Carbon::createFromFormat('d.m.Y', $r['Date'])->toDateString(),
                'rate_to_uzs' => (float) $r['Rate'] / max(1, (int) ($r['Nominal'] ?? 1)),
                'source' => 'CBU',
            ])->values();

        if ($rows->isEmpty()) {
            $this->warn('No rates for configured currencies in CBU response.');

            return self::FAILURE;
        }

        DB::table('exchange_rates')->upsert($rows->all(), ['currency_code', 'rate_date'], ['rate_to_uzs', 'source']);
        $fx->forget();
        $changed = $indexer->recalcSalary();

        $rows->each(fn ($r) => $this->line("{$r['currency_code']} {$r['rate_date']}: {$r['rate_to_uzs']}"));
        $this->info("Salaries recalculated: {$changed} offers changed.");

        return self::SUCCESS;
    }
}
