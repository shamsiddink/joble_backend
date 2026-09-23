<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Api\V1\OfferController;
use App\Http\Controllers\Controller;
use App\Http\Resources\OfferCardResource;
use App\Models\Offer;
use App\Services\OfferStats;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BookmarkController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $page = $request->user()->bookmarkedOffers()
            ->with(OfferController::CARD_RELATIONS)
            ->orderByPivot('created_at', 'desc')
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        $request->attributes->set('bookmarked_ids', $page->getCollection()->pluck('id')->all());

        return OfferCardResource::collection($page);
    }

    public function store(Request $request, Offer $offer, OfferStats $stats): Response
    {
        abort_unless($offer->isPublished(), 404);

        $changes = $request->user()->bookmarkedOffers()->syncWithoutDetaching([$offer->id]);
        if ($changes['attached']) {
            $stats->hit($offer->id, 'bookmarks');
        }

        return response()->noContent();
    }

    public function destroy(Request $request, Offer $offer): Response
    {
        $request->user()->bookmarkedOffers()->detach($offer->id);

        return response()->noContent();
    }
}
