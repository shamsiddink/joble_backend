<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Offer;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;

class ApplyController extends Controller
{
    /** Отклик на вакансию. Работает и для гостя, и с Bearer-токеном. */
    public function store(ApplyRequest $request, Offer $offer, ApplicationService $service): JsonResponse
    {
        $application = $service->apply($offer, $request->user('sanctum'), $request->validated(), $request->file('cv'));

        return (new ApplicationResource($application->load('offer.company', 'cv')))
            ->response()->setStatusCode(201);
    }
}
