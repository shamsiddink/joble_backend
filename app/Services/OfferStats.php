<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Дневная статистика вакансии (offer_daily_stats) и общий счётчик просмотров.
 *
 * Каждый просмотр — это две записи в БД, а на ленте их тысячи, поэтому счётчики
 * копятся в Redis и раз в минуту сбрасываются в таблицы командой stats:flush.
 * Без Redis (например, на файловом кэше) пишем сразу в БД, как раньше.
 */
class OfferStats
{
    private const COLUMNS = ['views', 'apply_clicks', 'bookmarks'];

    private const BUFFER = 'jobflow:stats';

    public function hit(int $offerId, string $column = 'views'): void
    {
        abort_unless(in_array($column, self::COLUMNS, true), 500);

        if ($this->buffered()) {
            Redis::hincrby(self::BUFFER.':'.now()->toDateString(), "{$offerId}:{$column}", 1);

            return;
        }

        $this->write($offerId, $column, 1);
    }

    /** Перенос накопленных счётчиков в БД: одним апдейтом на вакансию и день. */
    public function flush(): int
    {
        if (! $this->buffered()) {
            return 0;
        }

        $written = 0;

        // keys() отдаёт имена вместе с префиксом соединения, а hgetall() добавит его ещё раз
        $prefix = (string) config('database.redis.options.prefix');

        foreach (Redis::keys(self::BUFFER.':*') as $rawKey) {
            $key = str_starts_with($rawKey, $prefix) ? substr($rawKey, strlen($prefix)) : $rawKey;
            $day = substr($key, strrpos($key, ':') + 1);
            $counters = Redis::hgetall($key);
            Redis::del($key);

            foreach ($counters as $field => $amount) {
                [$offerId, $column] = explode(':', $field);
                if (! in_array($column, self::COLUMNS, true)) {
                    continue;
                }

                $this->write((int) $offerId, $column, (int) $amount, $day);
                $written++;
            }
        }

        return $written;
    }

    private function write(int $offerId, string $column, int $amount, ?string $day = null): void
    {
        DB::statement(
            "INSERT INTO offer_daily_stats (offer_id, day, {$column}) VALUES (?, ?, ?)
             ON CONFLICT (offer_id, day) DO UPDATE SET {$column} = offer_daily_stats.{$column} + EXCLUDED.{$column}",
            [$offerId, $day ?? now()->toDateString(), $amount],
        );

        if ($column === 'views') {
            DB::table('offers')->where('id', $offerId)->increment('views_count', $amount);
        }
    }

    private function buffered(): bool
    {
        return config('cache.default') === 'redis' || config('queue.default') === 'redis';
    }
}
