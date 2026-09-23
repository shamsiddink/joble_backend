<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Дневная статистика вакансии (offer_daily_stats) + общий счётчик просмотров.
 */
class OfferStats
{
    private const COLUMNS = ['views', 'apply_clicks', 'bookmarks'];

    public function hit(int $offerId, string $column = 'views'): void
    {
        abort_unless(in_array($column, self::COLUMNS, true), 500);

        DB::statement(
            "INSERT INTO offer_daily_stats (offer_id, day, {$column}) VALUES (?, current_date, 1)
             ON CONFLICT (offer_id, day) DO UPDATE SET {$column} = offer_daily_stats.{$column} + 1",
            [$offerId]
        );

        if ($column === 'views') {
            DB::table('offers')->where('id', $offerId)->increment('views_count');
        }
    }
}
