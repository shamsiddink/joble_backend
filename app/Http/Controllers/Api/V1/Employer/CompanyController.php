<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddMemberRequest;
use App\Http\Requests\CompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Http\Resources\MemberResource;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\OfferIndexer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CompanyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $companies = $request->user()->companies()
            ->withCount(['offers as active_offers_count' => fn ($q) => $q->where('status', OfferStatus::Published)])
            ->orderBy('name')
            ->get();

        return CompanyResource::collection($companies);
    }

    public function store(CompanyRequest $request): JsonResponse
    {
        $user = $request->user();

        $company = DB::transaction(function () use ($request, $user) {
            $company = new Company($request->validated());
            $company->slug = $request->input('slug') ?: $this->uniqueSlug($request->input('name'));
            $company->status = CompanyStatus::Pending;
            $company->save();
            $company->members()->attach($user->id, ['role' => CompanyRole::Owner->value]);
            $this->audit->log($user, $company, 'created');

            return $company;
        });

        return (new CompanyResource($user->companies()->find($company->id)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Company $company): CompanyResource
    {
        Gate::authorize('view', $company);

        return new CompanyResource($this->withRole($request, $company));
    }

    public function update(CompanyRequest $request, Company $company, OfferIndexer $indexer): CompanyResource
    {
        Gate::authorize('update', $company);

        $company->fill($request->validated());
        $dirty = array_keys($company->getDirty());
        $company->save();

        if (in_array('name', $dirty, true)) {
            $indexer->rebuildSearchForCompany($company->id);
        }
        $this->audit->log($request->user(), $company, 'updated', ['fields' => $dirty]);

        return new CompanyResource($this->withRole($request, $company));
    }

    public function uploadLogo(Request $request, Company $company, FileStorage $files): CompanyResource
    {
        Gate::authorize('update', $company);
        $request->validate([
            'logo' => ['required', 'file', 'mimes:'.implode(',', config('jobflow.logo_mimes')), 'max:'.config('jobflow.logo_max_kb')],
        ]);

        $company->logo_file_id = $files->store($request->file('logo'), $request->user(), 'logos')->id;
        $company->save();

        return new CompanyResource($this->withRole($request, $company));
    }

    public function members(Company $company): AnonymousResourceCollection
    {
        Gate::authorize('view', $company);

        return MemberResource::collection($company->members()->orderBy('full_name')->get());
    }

    public function addMember(AddMemberRequest $request, Company $company): AnonymousResourceCollection
    {
        Gate::authorize('update', $company);

        $user = User::where('email', $request->input('email'))->firstOrFail();
        abort_if($user->roleIn($company) === CompanyRole::Owner, 422, 'The owner role cannot be changed.');

        $company->members()->syncWithoutDetaching([$user->id => ['role' => $request->input('role')]]);
        $this->audit->log($request->user(), $company, 'member_added', ['user_id' => $user->id, 'role' => $request->input('role')]);

        return $this->members($company);
    }

    public function removeMember(Request $request, Company $company, User $user): Response
    {
        Gate::authorize('update', $company);
        abort_if($user->roleIn($company) === CompanyRole::Owner, 422, 'The owner cannot be removed.');

        $company->members()->detach($user->id);
        $this->audit->log($request->user(), $company, 'member_removed', ['user_id' => $user->id]);

        return response()->noContent();
    }

    private function withRole(Request $request, Company $company): Company
    {
        return $request->user()->companies()
            ->withCount(['offers as active_offers_count' => fn ($q) => $q->where('status', OfferStatus::Published)])
            ->find($company->id) ?? $company;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 70, '') ?: 'company';
        $slug = $base;
        for ($i = 2; Company::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
