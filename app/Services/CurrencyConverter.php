<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Пересчёт сумм между UZS / USD / EUR по последнему курсу ЦБ (представление v_latest_rates).
 */
class CurrencyConverter
{
    private const CACHE_KEY = 'fx:latest-rates';

    /** @var array<string, float>|null */
    private ?array $rates = null;

    /** @return array<string, float> курс валюты к UZS */
    public function rates(): array
    {
        return $this->rates ??= Cache::remember(self::CACHE_KEY, 3600, fn () => DB::table('v_latest_rates')
            ->pluck('rate_to_uzs', 'currency_code')
            ->mapWithKeys(fn ($rate, $code) => [trim($code) => (float) $rate])
            ->all());
    }

    public function supports(string $currency): bool
    {
        return array_key_exists(strtoupper($currency), $this->rates());
    }

    public function convert(?float $amount, string $from, string $to): ?float
    {
        if ($amount === null) {
            return null;
        }

        $rates = $this->rates();
        $from = strtoupper($from);
        $to = strtoupper($to);

        if ($from === $to || ! isset($rates[$from], $rates[$to])) {
            return $amount;
        }

        return $amount * $rates[$from] / $rates[$to];
    }

    public function toUzs(?float $amount, string $from): ?float
    {
        return $this->convert($amount, $from, 'UZS');
    }

    /** Округление для показа: сумы — до 1000, валюты — до 10. */
    public function round(?float $amount, string $currency): ?int
    {
        if ($amount === null) {
            return null;
        }

        $step = strtoupper($currency) === 'UZS' ? 1000 : 10;

        return (int) (round($amount / $step) * $step);
    }

    public function forget(): void
    {
        $this->rates = null;
        Cache::forget(self::CACHE_KEY);
    }
}
