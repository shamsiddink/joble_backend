<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\Offer;
use App\Services\ApplicationService;
use App\Services\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    /** Отклики на вакансию. ?status= */
    public function index(Request $request, Offer $offer): AnonymousResourceCollection
    {
        Gate::authorize('manage', $offer);
        $request->validate(['status' => ['nullable', Rule::enum(ApplicationStatus::class)]]);

        $page = $offer->applications()
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->with(['offer', 'cv'])
            ->latest()
            ->paginate($request->integer('per_page', config('jobflow.per_page')));

        return ApplicationResource::collection($page);
    }

    /** Открытие отклика рекрутером переводит его из new в viewed. */
    public function show(Request $request, Application $application, ApplicationService $service): ApplicationResource
    {
        Gate::authorize('review', $application);

        if ($application->status === ApplicationStatus::New) {
            $service->changeStatus($application, $request->user(), ApplicationStatus::Viewed);
        }

        return new ApplicationResource($application->load(['offer.company', 'cv', 'events']));
    }

    public function update(ApplicationStatusRequest $request, Application $application, ApplicationService $service): ApplicationResource
    {
        Gate::authorize('review', $application);

        $service->changeStatus(
            $application,
            $request->user(),
            ApplicationStatus::from($request->input('status')),
            $request->input('comment'),
        );

        return new ApplicationResource($application->load(['offer.company', 'cv', 'events']));
    }

    public function cv(Application $application, FileStorage $files): StreamedResponse
    {
        Gate::authorize('review', $application);
        abort_unless($application->cv, 404, 'No CV attached.');

        return $files->download($application->cv);
    }
}
