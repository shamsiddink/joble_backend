<?php

namespace App\Services;

use App\Enums\OfferSort;
use App\Models\Category;
use App\Models\Offer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use App\Support\Cache\Cached;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

/**
 * Лента вакансий: все фильтры из UI, сортировка, фасетные счётчики и точки для карты.
 *
 * Фильтры (все необязательные):
 *   q, category, region, city, company, work_mode[], experience[], work_type[],
 *   employment_type[], skills[], salary_min (+ currency), with_salary, published_within,
 *   bbox (west,south,east,north) — только для карты.
 */
class OfferSearch
{
    public function __construct(private readonly CurrencyConverter $fx) {}

    /**
     * Базовый запрос по опубликованным вакансиям с фильтрами.
     *
     * @param  list<string>  $except  фильтры, которые нужно пропустить (для фасетов)
     */
    public function query(array $f, array $except = []): Builder
    {
        $use = fn (string $key) => ! in_array($key, $except, true) && filled($f[$key] ?? null);
        $query = Offer::query()->published();

        if ($use('q')) {
            $this->applyText($query, $f['q']);
        }

        if ($use('category')) {
            $query->whereIn('offers.category_id', Category::select('id')->where('slug', $f['category']));
        }

        if ($use('bank')) {
            $query->whereIn('offers.bank_id', DB::table('banks')->select('id')->whereIn('slug', (array) $f['bank']));
        }

        if ($use('company')) {
            $query->whereIn('offers.company_id', DB::table('companies')->select('id')->where('slug', $f['company']));
        }

        foreach (['work_mode' => 'work_mode', 'experience' => 'experience_level', 'work_type' => 'work_type'] as $key => $column) {
            if ($use($key)) {
                $query->whereIn("offers.{$column}", (array) $f[$key]);
            }
        }

        if ($use('region') || $use('city')) {
            $query->whereExists(function (QueryBuilder $sub) use ($f, $use) {
                $sub->selectRaw('1')->from('offer_locations as ol')
                    ->join('cities as ci', 'ci.id', '=', 'ol.city_id')
                    ->whereColumn('ol.offer_id', 'offers.id');
                if ($use('city')) {
                    $sub->where('ci.slug', $f['city']);
                }
                if ($use('region')) {
                    $sub->join('regions as r', 'r.id', '=', 'ci.region_id')->where('r.code', $f['region']);
                }
            });
        }

        if ($use('employment_type')) {
            $query->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('offer_salaries as os')
                ->join('employment_types as et', 'et.id', '=', 'os.employment_type_id')
                ->whereColumn('os.offer_id', 'offers.id')
                ->whereIn('et.code', (array) $f['employment_type']));
        }

        if ($use('skills')) {
            foreach ((array) $f['skills'] as $slug) {
                $query->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')->from('offer_skills as osk')
                    ->join('skills as s', 's.id', '=', 'osk.skill_id')
                    ->whereColumn('osk.offer_id', 'offers.id')
                    ->where('s.slug', $slug));
            }
        }

        if ($use('salary_min')) {
            $minUzs = $this->fx->toUzs((float) $f['salary_min'], $f['currency'] ?? 'UZS');
            $query->where('offers.salary_max_uzs', '>=', (int) floor($minUzs));
        }

        if (! in_array('with_salary', $except, true) && filter_var($f['with_salary'] ?? false, FILTER_VALIDATE_BOOL)) {
            $query->whereNotNull('offers.salary_max_uzs');
        }

        if ($use('published_within')) {
            $query->where('offers.published_at', '>=', now()->subDays((int) $f['published_within']));
        }

        if ($use('bbox')) {
            [$west, $south, $east, $north] = array_map('floatval', explode(',', $f['bbox']));
            $query->whereExists(function (QueryBuilder $sub) use ($west, $south, $east, $north) {
                $sub->selectRaw('1')->from('offer_locations as olb')->whereColumn('olb.offer_id', 'offers.id');

                if (config('jobflow.postgis')) {
                    $sub->whereRaw('olb.location && ST_MakeEnvelope(?, ?, ?, ?, 4326)::geography', [$west, $south, $east, $north]);
                } else {
                    $sub->whereBetween('olb.lat', [$south, $north])->whereBetween('olb.lng', [$west, $east]);
                }
            });
        }

        return $query;
    }

    /** Сортировка ленты. По умолчанию: выделенные сверху, при поиске — по релевантности, затем по свежести. */
    public function sort(Builder $query, array $f): Builder
    {
        $sort = OfferSort::tryFrom($f['sort'] ?? '') ?? OfferSort::Default;

        switch ($sort) {
            case OfferSort::Latest:
                $query->orderByDesc('offers.published_at');
                break;
            case OfferSort::SalaryDesc:
                $query->orderByRaw('offers.salary_max_uzs DESC NULLS LAST');
                break;
            case OfferSort::SalaryAsc:
                $query->orderByRaw('offers.salary_min_uzs ASC NULLS LAST');
                break;
            default:
                // Индексируемый флаг вместо выражения с now(): лента идёт по offers_feed_featured_idx
                $query->orderByDesc('offers.is_featured');
                if (filled($f['q'] ?? null) && ($tsq = $this->prefixTsQuery($f['q']))) {
                    $query->orderByRaw("ts_rank(offers.search_vector, to_tsquery('simple', ?)) DESC", [$tsq]);
                }
                $query->orderByDesc('offers.published_at');
        }

        return $query->orderByDesc('offers.id');
    }

    /**
     * Счётчики для панели фильтров и ленты категорий. Каждый фасет считается
     * со всеми фильтрами, кроме своего собственного (как в UI: выбор не обнуляет соседей).
     */
    public function facets(array $f): array
    {
        return Cached::remember(
            Cached::FACETS,
            Cached::key('facets', $f + ['locale' => app()->getLocale()]),
            Cached::ttl('facets'),
            fn () => $this->computeFacets($f),
        );
    }

    /** Сами подсчёты: каждый блок считается с исключением своего фильтра. */
    private function computeFacets(array $f): array
    {
        // Самый частый случай — лента без фильтров. Разрезы по банкам, категориям
        // и регионам там совпадают со счётчиками материализованных представлений,
        // которые обновляет stats:refresh, поэтому тяжёлые джойны не нужны.
        $fromViews = $this->isEmptyFilter($f);

        // Блоки, чей фильтр сейчас не выбран, считаются по одной и той же выборке,
        // поэтому их собираем одним проходом через GROUPING SETS вместо запроса на блок.
        $simple = [
            'work_mode' => 'offers.work_mode',
            'experience' => 'offers.experience_level',
            'work_type' => 'offers.work_type',
        ];

        $inactive = array_filter($simple, fn (string $column, string $key) => ! isset($f[$key]), ARRAY_FILTER_USE_BOTH);
        $counts = $inactive ? $this->groupingSets($f, $inactive) : [];

        foreach ($simple as $key => $column) {
            $counts[$key] ??= $this->group($f, [$key], $column);
        }

        $banks = $fromViews
            ? $this->viewCounts('mv_bank_counts', 'bank_id', 'banks', 'slug')
            : $this->joinedGroup($f, ['bank'], 'banks as fb', 'fb.id', 'offers.bank_id', 'fb.slug');

        $categories = $fromViews
            ? $this->viewCounts('mv_category_counts', 'category_id', 'categories', 'slug')
            : $this->joinedGroup($f, ['category'], 'categories as cat', 'cat.id', 'offers.category_id', 'cat.slug');

        $employment = $this->query($f, ['employment_type'])->toBase()->reorder()
            ->join('offer_salaries as fos', 'fos.offer_id', '=', 'offers.id')
            ->join('employment_types as fet', 'fet.id', '=', 'fos.employment_type_id')
            ->select('fet.code as k')->selectRaw('count(DISTINCT offers.id) as c')->groupBy('fet.code')
            ->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();

        $regions = $fromViews ? $this->viewCounts('mv_region_counts', 'region_id', 'regions', 'code') : $this->query($f, ['region', 'city'])->toBase()->reorder()
            ->join('offer_locations as fol', 'fol.offer_id', '=', 'offers.id')
            ->join('cities as fci', 'fci.id', '=', 'fol.city_id')
            ->join('regions as fr', 'fr.id', '=', 'fci.region_id')
            ->select('fr.code as k')->selectRaw('count(DISTINCT offers.id) as c')->groupBy('fr.code')
            ->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();

        // Итог, «есть зарплата» и разрезы по дате — один проход с FILTER
        $totals = (array) $this->query($f, ['published_within', 'with_salary'])->toBase()->reorder()
            ->selectRaw('count(*) FILTER (WHERE '.$this->activeDateFilter($f).') AS "total"')
            ->selectRaw('count(*) FILTER (WHERE offers.salary_max_uzs IS NOT NULL AND '.$this->activeDateFilter($f).') AS "with_salary"')
            ->selectRaw('count(*) FILTER (WHERE offers.published_at >= now() - interval \'1 day\') AS "1"')
            ->selectRaw('count(*) FILTER (WHERE offers.published_at >= now() - interval \'3 days\') AS "3"')
            ->selectRaw('count(*) FILTER (WHERE offers.published_at >= now() - interval \'7 days\') AS "7"')
            ->selectRaw('count(*) FILTER (WHERE offers.published_at >= now() - interval \'14 days\') AS "14"')
            ->selectRaw('count(*) FILTER (WHERE offers.published_at >= now() - interval \'30 days\') AS "30"')
            ->first();

        return [
            'total' => (int) $totals['total'],
            'with_salary' => (int) $totals['with_salary'],
            // (object) — пустой фасет отдаём как {}, а не []
            'bank' => (object) $banks,
            'category' => (object) $categories,
            'region' => (object) $regions,
            'work_mode' => (object) $counts['work_mode'],
            'experience' => (object) $counts['experience'],
            'work_type' => (object) $counts['work_type'],
            'employment_type' => (object) $employment,
            'published_within' => (object) array_map('intval', array_intersect_key($totals, array_flip(['1', '3', '7', '14', '30']))),
        ];
    }

    /** Фильтр пустой, если не задано ничего, кроме служебных ключей вроде валюты. */
    private function isEmptyFilter(array $f): bool
    {
        return empty(array_diff_key(array_filter($f, fn ($v) => $v !== null && $v !== [] && $v !== ''), array_flip(['currency', 'sort'])));
    }

    /** Счётчики из материализованного представления: ключ справочника → число вакансий. */
    private function viewCounts(string $view, string $column, string $table, string $key): array
    {
        return DB::table($view.' as mv')
            ->join($table.' as d', 'd.id', '=', 'mv.'.$column)
            ->where('mv.offers', '>', 0)
            ->pluck('mv.offers', 'd.'.$key)
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * Постраничная выдача с кэшированным итогом: COUNT(*) по 200 тысячам строк
     * стоит дороже самой страницы, а общее число меняется медленно.
     */
    public function paginateWithCachedTotal(array $f, int $perPage, int $page, array $with = []): LengthAwarePaginator
    {
        $total = Cached::remember(
            Cached::FACETS,
            Cached::key('feed-total', $f),
            Cached::ttl('facets'),
            fn () => $this->query($f)->toBase()->getCountForPagination(),
        );

        $items = $this->sort($this->query($f), $f)
            ->with($with)
            ->forPage($page, $perPage)
            ->get();

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /** Условие по дате публикации для итогов: оно единственное, что отличает total от базовой выборки. */
    private function activeDateFilter(array $f): string
    {
        return isset($f['published_within'])
            ? "offers.published_at >= now() - interval '".((int) $f['published_within'])." days'"
            : 'TRUE';
    }

    /** Несколько разрезов одним сканом: GROUP BY GROUPING SETS ((a), (b), (c)). */
    private function groupingSets(array $f, array $columns): array
    {
        $sets = implode(', ', array_map(fn (string $column) => "({$column})", $columns));
        $select = implode(', ', $columns);

        $rows = $this->query($f, array_keys($columns))->toBase()->reorder()
            ->selectRaw($select)
            ->selectRaw('count(*) as c')
            ->groupByRaw("GROUPING SETS ({$sets})")
            ->get();

        $result = array_fill_keys(array_keys($columns), []);

        foreach ($rows as $row) {
            foreach ($columns as $key => $column) {
                $field = last(explode('.', $column));
                if ($row->{$field} !== null) {
                    $result[$key][$row->{$field}] = (int) $row->c;
                }
            }
        }

        return $result;
    }

    private function group(array $f, array $except, string $column): array
    {
        return $this->query($f, $except)->toBase()
            ->reorder()->select($column.' as k')->selectRaw('count(*) as c')
            ->groupBy($column)->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();
    }

    private function joinedGroup(array $f, array $except, string $table, string $left, string $right, string $key): array
    {
        return $this->query($f, $except)->toBase()->reorder()
            ->join($table, $left, '=', $right)
            ->select($key.' as k')->selectRaw('count(*) as c')->groupBy($key)
            ->pluck('c', 'k')->map(fn ($c) => (int) $c)->all();
    }

    /**
     * Точки для карты. С zoom < 12 — кластеры по сетке (~60 px), иначе отдельные вакансии.
     */
    public function mapPoints(array $f, ?int $zoom, int $limit = 2000, bool $minimal = false): array
    {
        return Cached::remember(
            Cached::MAP,
            Cached::key('map', $f + ['zoom' => $zoom, 'limit' => $limit, 'minimal' => $minimal]),
            Cached::ttl('map'),
            fn () => $this->computeMapPoints($f, $zoom, $limit, $minimal),
        );
    }

    private function computeMapPoints(array $f, ?int $zoom, int $limit, bool $minimal = false): array
    {
        $base = $this->query($f)->toBase()->reorder()
            ->join('offer_locations as mol', 'mol.offer_id', '=', 'offers.id');

        if ($zoom !== null && $zoom < 12) {
            $cell = 360 / (256 * (2 ** $zoom)) * 60; // градусов на ячейку сетки

            return $base
                ->join('categories as mcat2', 'mcat2.id', '=', 'offers.category_id')
                ->leftJoin('banks as mb2', 'mb2.id', '=', 'offers.bank_id')
                ->selectRaw('avg(mol.lat) AS lat, avg(mol.lng) AS lng, count(DISTINCT offers.id) AS count')
                ->selectRaw('(array_agg(offers.public_id ORDER BY offers.published_at DESC))[1:5] AS sample')
                ->selectRaw('mode() WITHIN GROUP (ORDER BY mcat2.slug) AS top_category')
                ->selectRaw('mode() WITHIN GROUP (ORDER BY mb2.slug) AS top_bank')
                ->groupByRaw('floor(mol.lat / ?), floor(mol.lng / ?)', [$cell, $cell])
                ->orderByDesc('count')
                ->limit($limit)
                ->get()
                ->map(fn ($r) => [
                    'type' => 'cluster',
                    'lat' => round((float) $r->lat, 5),
                    'lng' => round((float) $r->lng, 5),
                    'count' => (int) $r->count,
                    'category' => $r->top_category,
                    'bank' => $r->top_bank,
                    'sample' => $this->pgArray($r->sample),
                ])->all();
        }

        // У вакансии может быть несколько адресов — на карте нужна одна метка,
        // поэтому DISTINCT ON оставляет основную локацию каждой вакансии
        $points = $base
            ->join('companies as mc', 'mc.id', '=', 'offers.company_id')
            ->join('categories as mcat', 'mcat.id', '=', 'offers.category_id')
            ->leftJoin('banks as mb', 'mb.id', '=', 'offers.bank_id')
            ->selectRaw('DISTINCT ON (offers.id) offers.id, offers.public_id, offers.title, mc.name as company, '.
                'mcat.slug as category, mb.slug as bank, mb.color as bank_color, mol.lat, mol.lng, '.
                'offers.salary_min_uzs, offers.salary_max_uzs, offers.published_at')
            ->orderByRaw('offers.id, mol.is_primary DESC, mol.id');

        return DB::query()
            ->fromSub($points, 'p')
            ->orderByDesc('p.published_at')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => $minimal ? [
                // ?fields=minimal — только то, что нужно маркеру; подробности подгружаются при клике
                'type' => 'offer',
                'id' => $r->public_id,
                'bank' => $r->bank,
                'lat' => round((float) $r->lat, 5),
                'lng' => round((float) $r->lng, 5),
            ] : [
                'type' => 'offer',
                'id' => $r->public_id,
                'title' => $r->title,
                'company' => $r->company,
                // Слаг категории — фронт рисует на карте ту же иконку, что и в ленте категорий
                'category' => $r->category,
                // Банк вакансии: на карте маркер — логотип банка
                'bank' => $r->bank,
                'bank_color' => $r->bank_color,
                // 5 знаков — это ~1 метр, дальше только вес ответа
                'lat' => round((float) $r->lat, 5),
                'lng' => round((float) $r->lng, 5),
                'salary_min_uzs' => $r->salary_min_uzs !== null ? (int) $r->salary_min_uzs : null,
                'salary_max_uzs' => $r->salary_max_uzs !== null ? (int) $r->salary_max_uzs : null,
            ])->all();
    }

    /** Поиск: префиксный tsquery («pyth» найдёт python) + подстрока в заголовке («C#», «1C»). */
    private function applyText(Builder $query, string $q): void
    {
        $tsq = $this->prefixTsQuery($q);

        $query->where(function (Builder $w) use ($q, $tsq) {
            if ($tsq) {
                $w->whereRaw("offers.search_vector @@ to_tsquery('simple', ?)", [$tsq]);
            }
            $w->orWhere('offers.title', 'ILIKE', '%'.addcslashes($q, '%_\\').'%');
        });
    }

    private function prefixTsQuery(string $q): ?string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($q), $m);
        $tokens = array_slice(array_unique($m[0]), 0, 6);

        return $tokens ? implode(' & ', array_map(fn ($t) => $t.':*', $tokens)) : null;
    }

    private function normalize(array $f): array
    {
        unset($f['page'], $f['per_page'], $f['sort']);
        ksort($f);

        return array_map(fn ($v) => is_array($v) ? array_values(array_unique($v)) : $v, $f);
    }

    /** '{a,b}' → ['a','b'] */
    private function pgArray(?string $value): array
    {
        return $value ? array_values(array_filter(explode(',', trim($value, '{}')))) : [];
    }
}
