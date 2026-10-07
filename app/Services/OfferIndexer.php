<?php

namespace App\Services;

use App\Support\Cache\Cached;
use Illuminate\Support\Facades\DB;

/**
 * Пересчёт денормализованных полей вакансии в БД:
 * salary_min_uzs / salary_max_uzs и search_vector.
 */
class OfferIndexer
{
    public function refresh(int $offerId): void
    {
        $this->recalcSalary($offerId);
        $this->rebuildSearch($offerId);
    }

    /** null — все вакансии (после загрузки курсов ЦБ). Возвращает число изменённых строк. */
    public function recalcSalary(?int $offerId = null): int
    {
        return (int) DB::scalar('SELECT recalc_offer_salary(?)', [$offerId]);
    }

    /** null — все вакансии (например, после переименования компании). */
    public function rebuildSearch(?int $offerId = null): int
    {
        return (int) DB::scalar('SELECT rebuild_offer_search(?)', [$offerId]);
    }

    public function rebuildSearchForCompany(int $companyId): void
    {
        DB::table('offers')->where('company_id', $companyId)->pluck('id')
            ->each(fn (int $id) => $this->rebuildSearch($id));
    }

    public function refreshCounters(): void
    {
        DB::statement('REFRESH MATERIALIZED VIEW CONCURRENTLY mv_category_counts');
        DB::statement('REFRESH MATERIALIZED VIEW CONCURRENTLY mv_region_counts');
        DB::statement('REFRESH MATERIALIZED VIEW CONCURRENTLY mv_bank_counts');

        // Счётчики попадают в ленты категорий и банков — их кэш тоже устарел
        Cached::flush(Cached::DICTIONARIES, Cached::BANKS, Cached::FACETS);
    }
}
