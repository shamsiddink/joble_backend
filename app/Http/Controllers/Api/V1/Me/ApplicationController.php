<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Services\ApplicationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ApplicationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $page = $request->user()->applications()
            ->with(['offer.company', 'cv', 'events'])
            ->latest()
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        return ApplicationResource::collection($page);
    }

    public function withdraw(Application $application, Request $request, ApplicationService $service): ApplicationResource
    {
        Gate::authorize('withdraw', $application);

        $service->withdraw($application, $request->user());

        return new ApplicationResource($application->load(['offer.company', 'cv', 'events']));
    }
}
