<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OfferFilterRequest;
use App\Http\Requests\OfferMapRequest;
use App\Http\Resources\OfferCardResource;
use App\Http\Resources\OfferResource;
use App\Models\Offer;
use App\Services\OfferSearch;
use App\Services\OfferStats;
use App\Support\Cache\Cached;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OfferController extends Controller
{
    public const CARD_RELATIONS = ['company', 'category', 'bank', 'locations.city', 'skills', 'salaries.employmentType'];

    public function index(OfferFilterRequest $request, OfferSearch $search): AnonymousResourceCollection
    {
        $filters = $request->filters();
        $perPage = $request->integer('per_page', config('jobflow.per_page'));

        // ?paginate=cursor — выдача по курсору: без COUNT(*) и без перебора предыдущих страниц,
        // подходит для бесконечной прокрутки. По умолчанию остаётся привычная постраничная выдача.
        $byCursor = $request->query('paginate') === 'cursor';

        $load = fn () => $byCursor
            ? $search->sort($search->query($filters), $filters)
                ->with(self::CARD_RELATIONS)
                ->cursorPaginate($perPage)
                ->withQueryString()
            : $search->paginateWithCachedTotal($filters, $perPage, $request->integer('page', 1), self::CARD_RELATIONS)
                ->withQueryString();

        // Гостю страница ленты одинаковая, поэтому её кэшируем;
        // авторизованному дорисовываются закладки, для него берём свежую выборку
        $page = $request->user()
            ? $load()
            : Cached::remember(
                Cached::OFFERS,
                Cached::key('feed', $filters + [
                    'page' => $request->integer('page', 1),
                    'cursor' => $request->query('cursor'),
                    'mode' => $byCursor ? 'cursor' : 'page',
                    'per_page' => $perPage,
                    'locale' => app()->getLocale(),
                    'currency' => OfferCardResource::displayCurrency($request),
                ]),
                Cached::ttl('feed'),
                $load,
            );

        $this->markBookmarks($request, $page->getCollection());

        return OfferCardResource::collection($page)
            ->additional(['meta' => ['currency' => OfferCardResource::displayCurrency($request)]]);
    }

    public function facets(OfferFilterRequest $request, OfferSearch $search): JsonResponse
    {
        return response()->json(['data' => $search->facets($request->filters())]);
    }

    public function map(OfferMapRequest $request, OfferSearch $search): JsonResponse
    {
        $zoom = $request->filled('zoom') ? $request->integer('zoom') : null;
        $limit = $request->integer('limit', 2000);
        $points = $search->mapPoints($request->filters(), $zoom, $limit, $request->query('fields') === 'minimal');

        return response()->json([
            'data' => $points,
            'meta' => [
                'mode' => $zoom !== null && $zoom < 12 ? 'clusters' : 'offers',
                'count' => count($points),
                'limit' => $limit,
                'truncated' => count($points) >= $limit,
            ],
        ]);
    }

    public function show(Request $request, Offer $offer, OfferStats $stats): OfferResource
    {
        abort_unless($offer->isPublished(), 404);

        // Тело вакансии меняется редко — держим загруженную модель со связями в кэше
        $offer = Cached::remember(
            Cached::OFFERS,
            Cached::key('offer', ['id' => $offer->public_id, 'locale' => app()->getLocale()]),
            Cached::ttl('offer'),
            fn () => $offer->load([...self::CARD_RELATIONS, 'locations.city.region', 'salaries.employmentType']),
        );
        $this->markBookmarks($request, collect([$offer]));

        // Просмотр считаем после отправки ответа
        dispatch(fn () => $stats->hit($offer->id))->afterResponse();

        return new OfferResource($offer);
    }

    /** Для авторизованного пользователя отмечаем закладки в выдаче (is_bookmarked). */
    private function markBookmarks(Request $request, Collection $offers): void
    {
        $user = $request->user('sanctum');
        if (! $user || $offers->isEmpty()) {
            return;
        }

        // Ресурсы читают атрибуты базового запроса (FormRequest — отдельный экземпляр)
        request()->attributes->set('bookmarked_ids', DB::table('bookmarks')
            ->where('user_id', $user->id)
            ->whereIn('offer_id', $offers->pluck('id'))
            ->pluck('offer_id')->map(fn ($id) => (int) $id)->all());
    }
}
