<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyStatus;
use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Services\FileStorage;
use App\Support\Cache\Cached;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    /** Каталог компаний: поиск, фильтр по банку, счётчик открытых вакансий. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'bank' => ['nullable', 'string', 'exists:banks,slug'],
            'with_offers' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.config('jobflow.per_page_max')],
        ]);

        $page = Cached::remember(
            Cached::COMPANIES,
            Cached::key('companies', $request->only(['q', 'bank', 'with_offers', 'page', 'per_page']) + ['locale' => app()->getLocale()]),
            Cached::ttl('companies'),
            fn () => Company::query()
            ->where('status', '!=', CompanyStatus::Blocked->value)
            ->when($request->query('q'), fn ($query, string $term) => $query
                ->where('name', 'ILIKE', '%'.addcslashes($term, '%_\\').'%'))
            ->when($request->query('bank'), fn ($query, string $slug) => $query
                ->whereIn('bank_id', fn ($sub) => $sub->select('id')->from('banks')->where('slug', $slug)))
            // Счётчик одним GROUP BY вместо подзапроса на каждую компанию
            ->leftJoinSub(
                DB::table('offers')->selectRaw('company_id, count(*) as cnt')
                    ->where('status', OfferStatus::Published->value)->whereNull('deleted_at')
                    ->groupBy('company_id'),
                'oc',
                'oc.company_id',
                '=',
                'companies.id',
            )
            ->select('companies.*')
            ->selectRaw('coalesce(oc.cnt, 0) as active_offers_count')
            ->when($request->boolean('with_offers'), fn ($query) => $query->where('oc.cnt', '>', 0))
            ->with('bank')
            ->orderByDesc('active_offers_count')
            ->orderBy('name')
            ->paginate($request->integer('per_page', config('jobflow.per_page')))
            ->withQueryString(),
        );

        return CompanyResource::collection($page);
    }

    public function show(Company $company): CompanyResource
    {
        abort_if($company->status === CompanyStatus::Blocked, 404);

        $company->loadCount(['offers as active_offers_count' => fn ($q) => $q->where('status', OfferStatus::Published)]);
        $company->load('bank');

        return new CompanyResource($company);
    }

    public function logo(Company $company, FileStorage $files): StreamedResponse
    {
        abort_unless($company->logo, 404);

        return $files->download($company->logo)->setPublic()->setMaxAge(86400);
    }
}
