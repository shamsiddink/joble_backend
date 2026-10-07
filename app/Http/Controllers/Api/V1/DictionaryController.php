<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ExperienceLevel;
use App\Enums\OfferSort;
use App\Enums\SalaryPeriod;
use App\Enums\WorkMode;
use App\Enums\WorkType;
use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\PricingPlanResource;
use App\Http\Resources\RegionResource;
use App\Http\Resources\SkillResource;
use App\Models\Category;
use App\Models\EmploymentType;
use App\Models\PricingPlan;
use App\Models\Region;
use App\Models\Skill;
use App\Services\CurrencyConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Support\Cache\Cached;
use Illuminate\Support\Facades\DB;

class DictionaryController extends Controller
{
    /** Лента категорий со счётчиками (из mv_category_counts). */
    public function categories(): AnonymousResourceCollection
    {
        $categories = Cached::remember(
            Cached::DICTIONARIES,
            Cached::key('categories', ['locale' => app()->getLocale()]),
            Cached::ttl('dictionaries'),
            fn () => Category::query()
            ->where('is_active', true)
            ->leftJoin('mv_category_counts as mv', 'mv.category_id', '=', 'categories.id')
            ->select('categories.*', DB::raw('coalesce(mv.offers, 0) as offers_count'))
            ->orderBy('sort')
            ->get(),
        );

        return CategoryResource::collection($categories)
            ->additional(['meta' => ['total_offers' => (int) $categories->sum('offers_count')]]);
    }

    /** 14 регионов с городами и счётчиками для карты. */
    public function regions(): AnonymousResourceCollection
    {
        $regions = Cached::remember(
            Cached::DICTIONARIES,
            Cached::key('regions', ['locale' => app()->getLocale()]),
            Cached::ttl('dictionaries'),
            fn () => Region::query()
            ->with('cities')
            ->leftJoin('mv_region_counts as mv', 'mv.region_id', '=', 'regions.id')
            ->select('regions.*', DB::raw('coalesce(mv.offers, 0) as offers_count'))
            ->orderBy('sort')
            ->get(),
        );

        return RegionResource::collection($regions);
    }

    /** Автодополнение навыков: ?q=pyt&category=python */
    public function skills(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'exists:categories,slug'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $q = mb_strtolower(trim((string) $request->query('q')));

        $skills = Skill::query()
            ->when($q !== '', fn ($query) => $query
                ->whereRaw('lower(name) LIKE ?', ['%'.addcslashes($q, '%_\\').'%'])
                ->orderByRaw('position(? in lower(name))', [$q]))
            ->when($request->query('category'), fn ($query, $slug) => $query
                ->whereIn('category_id', Category::select('id')->where('slug', $slug)))
            ->orderBy('name')
            ->limit($request->integer('limit', $q === '' ? 200 : 20))
            ->get();

        return SkillResource::collection($skills);
    }

    /** Всё, что нужно фронту для фильтров, одним запросом. */
    public function dictionaries(CurrencyConverter $fx): JsonResponse
    {
        $enum = fn (string $class) => array_map(fn ($case) => $case->value, $class::cases());

        // Курсы валют обновляются раз в сутки — держим ответ в кэше целиком
        $data = Cached::remember(
            Cached::DICTIONARIES,
            Cached::key('dictionaries', ['locale' => app()->getLocale()]),
            Cached::ttl('dictionaries'),
            fn () => [
            'experience_levels' => $enum(ExperienceLevel::class),
            'work_modes' => $enum(WorkMode::class),
            'work_types' => $enum(WorkType::class),
            'salary_periods' => $enum(SalaryPeriod::class),
            'sort_options' => $enum(OfferSort::class),
            'published_within' => [1, 3, 7, 14, 30],
            'employment_types' => EmploymentType::orderBy('sort')->get()
                ->map(fn ($t) => ['code' => $t->code, 'name' => $t->localizedName()]),
            'currencies' => DB::table('currencies')->orderBy('sort')->get()
                ->map(fn ($c) => [
                    'code' => trim($c->code),
                    'symbol' => $c->symbol,
                    'rate_to_uzs' => $fx->rates()[trim($c->code)] ?? null,
                ]),
            'rates_date' => DB::table('exchange_rates')->max('rate_date'),
            ],
        );

        return response()->json(['data' => $data]);
    }

    public function plans(): AnonymousResourceCollection
    {
        $plans = Cached::remember(
            Cached::DICTIONARIES,
            Cached::key('plans', ['locale' => app()->getLocale()]),
            Cached::ttl('dictionaries'),
            fn () => PricingPlan::where('is_active', true)->orderBy('price_uzs')->get(),
        );

        return PricingPlanResource::collection($plans);
    }
}
