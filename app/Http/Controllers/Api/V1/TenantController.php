<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\TenantMemberRequest;
use App\Http\Requests\TenantRequest;
use App\Http\Resources\TenantResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Рабочие пространства: список своих, создание и участники.
 * Кабинет работодателя выбирает пространство заголовком X-Tenant или поддоменом.
 */
class TenantController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $tenants = $request->user()->tenants()
            ->withCount(['companies', 'offers'])
            ->orderBy('tenants.name')
            ->get();

        return TenantResource::collection($tenants);
    }

    public function store(TenantRequest $request): JsonResponse
    {
        $user = $request->user();

        $tenant = DB::transaction(function () use ($request, $user) {
            $tenant = new Tenant($request->safe()->only(['name', 'settings']));
            $tenant->slug = $request->input('slug') ?: $this->uniqueSlug($request->input('name'));
            $tenant->save();
            $tenant->members()->attach($user->id, ['role' => CompanyRole::Owner->value]);
            $this->audit->log($user, $tenant, 'created');

            return $tenant;
        });

        return (new TenantResource($user->tenants()->withCount(['companies', 'offers'])->find($tenant->id)))
            ->response()->setStatusCode(201);
    }

    /** Текущее пространство (по X-Tenant / поддомену). */
    public function current(TenantContext $context): TenantResource
    {
        $tenant = $context->get();
        abort_unless($tenant, 404, 'No workspace selected.');

        return new TenantResource($tenant->loadCount(['companies', 'offers']));
    }

    public function update(TenantRequest $request, TenantContext $context): TenantResource
    {
        $tenant = $this->manageable($request, $context);
        $tenant->fill($request->safe()->only(['name', 'slug', 'settings']))->save();
        $this->audit->log($request->user(), $tenant, 'updated');

        return new TenantResource($tenant->loadCount(['companies', 'offers']));
    }

    public function members(Request $request, TenantContext $context): JsonResponse
    {
        $tenant = $context->get();
        abort_unless($tenant && $request->user()->tenants()->whereKey($tenant->id)->exists(), 403);

        return response()->json(['data' => $tenant->members()->orderBy('full_name')->get()
            ->map(fn (User $member) => [
                'user_id' => $member->id,
                'full_name' => $member->full_name,
                'email' => $member->email,
                'role' => $member->pivot->role,
                'added_at' => $member->pivot->created_at,
            ])]);
    }

    public function addMember(TenantMemberRequest $request, TenantContext $context): JsonResponse
    {
        $tenant = $this->manageable($request, $context);
        $member = User::where('email', $request->input('email'))->firstOrFail();
        abort_if($this->roleOf($tenant, $member) === CompanyRole::Owner->value, 422, 'The owner role cannot be changed.');

        $tenant->members()->syncWithoutDetaching([$member->id => ['role' => $request->input('role')]]);
        $this->audit->log($request->user(), $tenant, 'member_added', ['user_id' => $member->id]);

        return $this->members($request, $context);
    }

    public function removeMember(Request $request, TenantContext $context, User $user): Response
    {
        $tenant = $this->manageable($request, $context);
        abort_if($this->roleOf($tenant, $user) === CompanyRole::Owner->value, 422, 'The owner cannot be removed.');

        $tenant->members()->detach($user->id);
        $this->audit->log($request->user(), $tenant, 'member_removed', ['user_id' => $user->id]);

        return response()->noContent();
    }

    private function manageable(Request $request, TenantContext $context): Tenant
    {
        $tenant = $context->get();
        abort_unless($tenant, 404, 'No workspace selected.');
        abort_unless(
            in_array($this->roleOf($tenant, $request->user()), [CompanyRole::Owner->value, CompanyRole::Admin->value], true),
            403,
            'Only workspace owners and admins can do this.',
        );

        return $tenant;
    }

    private function roleOf(Tenant $tenant, User $user): ?string
    {
        return DB::table('tenant_members')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->value('role');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'workspace';
        $slug = $base;
        for ($i = 2; Tenant::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
