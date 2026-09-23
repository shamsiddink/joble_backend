<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyStatus;
use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Services\FileStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    public function show(Company $company): CompanyResource
    {
        abort_if($company->status === CompanyStatus::Blocked, 404);

        $company->loadCount(['offers as active_offers_count' => fn ($q) => $q->where('status', OfferStatus::Published)]);

        return new CompanyResource($company);
    }

    public function logo(Company $company, FileStorage $files): StreamedResponse
    {
        abort_unless($company->logo, 404);

        return $files->download($company->logo)->setPublic()->setMaxAge(86400);
    }
}
