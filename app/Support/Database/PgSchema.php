<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Помощники для того, чего нет в Schema Builder: CHECK-ограничения и гео-колонки PostGIS.
 */
final class PgSchema
{
    /** CHECK (column IN (...)). NULL проходит проверку — обязательность задаётся NOT NULL. */
    public static function check(string $table, string $column, array $values): void
    {
        $list = implode(', ', array_map(fn (string $v) => "'".str_replace("'", "''", $v)."'", $values));

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_check CHECK ({$column} IN ({$list}))");
    }

    /** Произвольное CHECK-ограничение. */
    public static function constraint(string $table, string $name, string $expression): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name}_check CHECK ({$expression})");
    }

    /**
     * Колонка location geography(Point) вычисляется из lat/lng.
     * Приложение пишет только lat/lng, PostGIS-индекс строится по location.
     *
     * Без PostGIS (JOBFLOW_POSTGIS=false) колонка не создаётся, а выборка по области
     * карты идёт по обычному индексу (lat, lng) — см. OfferSearch::query().
     */
    public static function geoPointFromLatLng(string $table, bool $gistIndex = true): void
    {
        if (! config('jobflow.postgis')) {
            DB::statement("CREATE INDEX {$table}_lat_lng_idx ON {$table} (lat, lng)");

            return;
        }

        DB::statement(
            "ALTER TABLE {$table} ADD COLUMN location geography(Point, 4326) ".
            'GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(lng, lat), 4326)::geography) STORED'
        );

        if ($gistIndex) {
            DB::statement("CREATE INDEX {$table}_location_gist ON {$table} USING gist (location)");
        }
    }
}
