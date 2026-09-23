<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Последний курс по каждой валюте (UZS = 1)
        DB::statement(<<<'SQL'
            CREATE VIEW v_latest_rates AS
            SELECT 'UZS'::char(3) AS currency_code, 1::numeric AS rate_to_uzs
            UNION ALL
            (SELECT DISTINCT ON (currency_code) currency_code, rate_to_uzs
               FROM exchange_rates
              ORDER BY currency_code, rate_date DESC)
        SQL);

        // Счётчики ленты категорий и карты без фильтров. Обновляет команда stats:refresh.
        DB::statement(<<<'SQL'
            CREATE MATERIALIZED VIEW mv_category_counts AS
            SELECT c.id AS category_id, count(o.id) AS offers
              FROM categories c
              LEFT JOIN offers o ON o.category_id = c.id
                                AND o.status = 'published' AND o.deleted_at IS NULL
             GROUP BY c.id
        SQL);
        DB::statement('CREATE UNIQUE INDEX mv_category_counts_pk ON mv_category_counts (category_id)');

        DB::statement(<<<'SQL'
            CREATE MATERIALIZED VIEW mv_region_counts AS
            SELECT r.id AS region_id, count(DISTINCT o.id) AS offers
              FROM regions r
              LEFT JOIN cities ci          ON ci.region_id = r.id
              LEFT JOIN offer_locations ol ON ol.city_id = ci.id
              LEFT JOIN offers o           ON o.id = ol.offer_id
                                          AND o.status = 'published' AND o.deleted_at IS NULL
             GROUP BY r.id
        SQL);
        DB::statement('CREATE UNIQUE INDEX mv_region_counts_pk ON mv_region_counts (region_id)');

        // Нормализованная зарплата: максимум по всем типам занятости, месяц, UZS.
        // p_offer_id = NULL — пересчитать все (после загрузки курсов ЦБ).
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION recalc_offer_salary(p_offer_id bigint DEFAULT NULL)
            RETURNS integer LANGUAGE plpgsql AS $$
            DECLARE affected integer;
            BEGIN
                UPDATE offers o
                   SET salary_min_uzs = s.min_uzs,
                       salary_max_uzs = s.max_uzs
                  FROM (
                        SELECT o2.id AS offer_id,
                               max(os.amount_min * r.rate_to_uzs * k.f)::bigint                          AS min_uzs,
                               max(coalesce(os.amount_max, os.amount_min) * r.rate_to_uzs * k.f)::bigint AS max_uzs
                          FROM offers o2
                          LEFT JOIN offer_salaries os ON os.offer_id = o2.id
                          LEFT JOIN v_latest_rates r  ON r.currency_code = os.currency_code
                          LEFT JOIN LATERAL (SELECT CASE os.period
                                                      WHEN 'hour' THEN 168
                                                      WHEN 'day'  THEN 21
                                                      WHEN 'year' THEN 1.0 / 12
                                                      ELSE 1 END AS f) k ON true
                         WHERE p_offer_id IS NULL OR o2.id = p_offer_id
                         GROUP BY o2.id
                       ) s
                 WHERE o.id = s.offer_id
                   AND (o.salary_min_uzs, o.salary_max_uzs) IS DISTINCT FROM (s.min_uzs, s.max_uzs);
                GET DIAGNOSTICS affected = ROW_COUNT;
                RETURN affected;
            END $$
        SQL);

        // Поисковый вектор. Конфиг 'simple': тексты смешанные (uz/ru/en), стемминг одного языка вредит.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION rebuild_offer_search(p_offer_id bigint DEFAULT NULL)
            RETURNS integer LANGUAGE plpgsql AS $$
            DECLARE affected integer;
            BEGIN
                UPDATE offers o
                   SET search_vector =
                         setweight(to_tsvector('simple', o.title), 'A')
                      || setweight(to_tsvector('simple', coalesce(
                             (SELECT c.name FROM companies c WHERE c.id = o.company_id), '')), 'B')
                      || setweight(to_tsvector('simple', coalesce(
                             (SELECT string_agg(sk.name, ' ')
                                FROM offer_skills os JOIN skills sk ON sk.id = os.skill_id
                               WHERE os.offer_id = o.id), '')), 'B')
                      || setweight(to_tsvector('simple', left(o.description, 5000)), 'D')
                 WHERE p_offer_id IS NULL OR o.id = p_offer_id;
                GET DIAGNOSTICS affected = ROW_COUNT;
                RETURN affected;
            END $$
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS rebuild_offer_search(bigint)');
        DB::statement('DROP FUNCTION IF EXISTS recalc_offer_salary(bigint)');
        DB::statement('DROP MATERIALIZED VIEW IF EXISTS mv_region_counts');
        DB::statement('DROP MATERIALIZED VIEW IF EXISTS mv_category_counts');
        DB::statement('DROP VIEW IF EXISTS v_latest_rates');
    }
};
