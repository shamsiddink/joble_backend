<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavedSearchRequest;
use App\Http\Resources\SavedSearchResource;
use App\Models\SavedSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SavedSearchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return SavedSearchResource::collection($request->user()->savedSearches()->latest()->get());
    }

    public function store(SavedSearchRequest $request): JsonResponse
    {
        abort_if($request->user()->savedSearches()->count() >= 20, 422, 'Saved search limit reached (20).');

        $search = $request->user()->savedSearches()->create($request->payload());

        return (new SavedSearchResource($search->refresh()))->response()->setStatusCode(201);
    }

    public function update(SavedSearchRequest $request, SavedSearch $savedSearch): SavedSearchResource
    {
        $this->ensureOwner($request, $savedSearch);
        $savedSearch->update($request->payload());

        return new SavedSearchResource($savedSearch);
    }

    public function destroy(Request $request, SavedSearch $savedSearch): Response
    {
        $this->ensureOwner($request, $savedSearch);
        $savedSearch->delete();

        return response()->noContent();
    }

    private function ensureOwner(Request $request, SavedSearch $search): void
    {
        abort_unless($search->user_id === $request->user()->id, 404);
    }
}
