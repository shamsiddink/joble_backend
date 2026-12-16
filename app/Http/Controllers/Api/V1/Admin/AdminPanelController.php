<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CompanyStatus;
use App\Enums\OfferStatus;
use App\Http\Controllers\Api\V1\OfferController as PublicOfferController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminCompanyResource;
use App\Http\Resources\OfferResource;
use App\Models\BankRequest;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyVerification;
use App\Models\Offer;
use App\Models\OfferReport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TeamInvitations;
use App\Support\BankVerification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Админ-панель сайта (/admin на фронтенде): сводка, компании, карточка вакансии, пользователи.
 * Модерация вакансий и подтверждение/блокировка компаний — в ModerationController.
 */
class AdminPanelController extends Controller
{
    private const PER_PAGE_MAX = 100;

    public function __construct(private readonly AuditLogger $audit) {}

    /** Счётчики для «Обзора» и бейджей меню */
    public function stats(): JsonResponse
    {
        $companies = Company::query()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(verified_at) as verified')
            ->selectRaw('count(*) filter (where status = ?) as blocked', [CompanyStatus::Blocked->value])
            ->first();

        $users = User::query()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(*) filter (where created_at >= ?) as new_7d', [now()->subDays(7)])
            ->selectRaw('count(*) filter (where is_blocked) as blocked')
            ->first();

        return response()->json(['data' => [
            'offers_moderation' => Offer::where('status', OfferStatus::Moderation)->count(),
            'offers_published' => Offer::where('status', OfferStatus::Published)->count(),
            'verifications_pending' => CompanyVerification::where('status', CompanyVerification::PENDING_REVIEW)->count(),
            'reports_open' => OfferReport::open()->count(),
            'bank_requests_new' => BankRequest::where('status', 'new')->count(),
            'invitations_pending' => CompanyInvitation::pending()->count(),
            'companies_total' => (int) $companies->total,
            'companies_verified' => (int) $companies->verified,
            'companies_blocked' => (int) $companies->blocked,
            'users_total' => (int) $users->total,
            'users_new_7d' => (int) $users->new_7d,
            'users_blocked' => (int) $users->blocked,
        ]]);
    }

    /** ?q=kapital&status=active|pending|blocked&verified=yes|no */
    public function companies(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CompanyStatus::class)],
            'verified' => ['nullable', Rule::in(['yes', 'no'])],
        ]);

        $page = Company::query()
            ->with('bank')
            ->withCount(['members', 'offers', 'offers as active_offers_count' => fn (Builder $q) => $q->where('status', OfferStatus::Published)])
            ->when($request->query('q'), function (Builder $query, string $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'ilike', $like)
                    ->orWhere('slug', 'ilike', $like)
                    ->orWhere('legal_name', 'ilike', $like)
                    ->orWhere('tin', 'ilike', $like)
                    ->orWhere('hr_email', 'ilike', $like));
            })
            ->when($request->query('status'), fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($request->query('verified') === 'yes', fn (Builder $q) => $q->whereNotNull('verified_at'))
            ->when($request->query('verified') === 'no', fn (Builder $q) => $q->whereNull('verified_at'))
            ->latest('id')
            ->paginate($this->perPage($request));

        return AdminCompanyResource::collection($page);
    }

    /** Карточка банка: профиль, команда, вакансии, приглашения и заявки на проверку */
    public function company(Company $company): JsonResponse
    {
        $company->load('bank')->loadCount(['members', 'offers', 'offers as active_offers_count' => fn (Builder $q) => $q->where('status', OfferStatus::Published)]);

        $members = $company->members()->orderBy('company_members.created_at')->get()->map(fn (User $user) => [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->pivot->role,
            'added_at' => $user->pivot->created_at ? Carbon::parse($user->pivot->created_at)->toIso8601String() : null,
            'is_blocked' => (bool) $user->is_blocked,
        ]);

        $offers = $company->offers()->latest('id')->limit(50)->get(['id', 'public_id', 'title', 'status', 'published_at', 'created_at'])
            ->map(fn (Offer $offer) => [
                'id' => $offer->public_id,
                'title' => $offer->title,
                'status' => $offer->status,
                'published_at' => $offer->published_at?->toIso8601String(),
                'created_at' => $offer->created_at?->toIso8601String(),
            ]);

        $verifications = CompanyVerification::where('company_id', $company->id)->latest('id')->limit(20)->get()
            ->map(fn (CompanyVerification $item) => [
                'id' => $item->id,
                'method' => $item->method,
                'status' => $item->status,
                'email' => $item->email,
                'contact_name' => $item->contact_name,
                'contact_phone' => $item->contact_phone,
                'note' => $item->note,
                'created_at' => $item->created_at?->toIso8601String(),
                'reviewed_at' => $item->reviewed_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => (new AdminCompanyResource($company))->resolve(request()),
            'meta' => [
                'verified_at' => $company->verified_at?->toIso8601String(),
                'members' => $members,
                'offers' => $offers,
                'invites' => CompanyInvitation::where('company_id', $company->id)->pending()->count(),
                'seats' => app(TeamInvitations::class)->seats($company),
                'verifications' => $verifications,
            ],
        ]);
    }

    /** Снять блокировку: подтверждённый банк снова активен, неподтверждённый возвращается в «ждёт проверки» */
    public function unblockCompany(Request $request, Company $company): AdminCompanyResource
    {
        abort_unless($company->status === CompanyStatus::Blocked, 409, $this->text('Kompaniya bloklanmagan.', 'Компания не заблокирована.', 'Company is not blocked.'));

        $company->forceFill(['status' => $company->verified_at ? CompanyStatus::Active : CompanyStatus::Pending])->save();
        $this->audit->log($request->user(), $company, 'unblocked');

        return new AdminCompanyResource($company->load('bank'));
    }

    /** Вакансия в любом статусе — для проверки перед решением */
    public function offer(Offer $offer): JsonResponse
    {
        $offer->load([...PublicOfferController::CARD_RELATIONS, 'locations.city.region', 'salaries.employmentType', 'author']);

        return response()->json([
            'data' => array_merge((new OfferResource($offer))->resolve(request()), ['status' => $offer->status]),
            'meta' => [
                'status' => $offer->status,
                'rejection_reason' => $offer->rejection_reason,
                'reports_open' => $offer->reports()->open()->count(),
                'company' => [
                    'id' => $offer->company_id,
                    'status' => $offer->company?->status,
                    'is_verified' => $offer->company?->verified_at !== null,
                ],
                'author' => $offer->author ? [
                    'id' => $offer->author->id,
                    'full_name' => $offer->author->full_name,
                    'email' => $offer->author->email,
                    'phone' => $offer->author->phone,
                ] : null,
                'updated_at' => $offer->updated_at?->toIso8601String(),
                // Числовой id — для полной формы правки (/admin/r/offers/{id})
                'record_id' => $offer->id,
            ],
        ]);
    }

    /** ?q=…&filter=all|employer|admin|blocked */
    public function users(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', Rule::in(['all', 'employer', 'admin', 'blocked'])],
        ]);

        $page = User::query()
            ->with('companies:id,name')
            ->when($request->query('q'), function (Builder $query, string $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';
                $query->where(fn (Builder $q) => $q->where('full_name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'ilike', $like));
            })
            ->when($request->query('filter') === 'employer', fn (Builder $q) => $q->whereHas('companies'))
            ->when($request->query('filter') === 'admin', fn (Builder $q) => $q->where('is_admin', true))
            ->when($request->query('filter') === 'blocked', fn (Builder $q) => $q->where('is_blocked', true))
            ->latest('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (User $user) => $this->presentUser($user)),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Блокировка: вход и все открытые сессии закрываются сразу */
    public function blockUser(Request $request, User $user): JsonResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => [$this->text(
                'Oʻzingizni bloklay olmaysiz.',
                'Нельзя заблокировать самого себя.',
                'You cannot block yourself.',
            )]]);
        }
        if ($user->is_admin) {
            throw ValidationException::withMessages(['user' => [$this->text(
                'Administratorni bloklab boʻlmaydi — avval admin huquqini oling.',
                'Администратора заблокировать нельзя — сначала снимите права администратора.',
                'An administrator cannot be blocked — remove admin rights first.',
            )]]);
        }

        DB::transaction(function () use ($user) {
            $user->forceFill(['is_blocked' => true])->save();
            $user->tokens()->delete();
        });
        $this->audit->log($request->user(), $user, 'blocked', array_filter(['reason' => $request->input('reason')]));

        return response()->json(['data' => $this->presentUser($user->load('companies:id,name'))]);
    }

    public function unblockUser(Request $request, User $user): JsonResponse
    {
        $user->forceFill(['is_blocked' => false])->save();
        $this->audit->log($request->user(), $user, 'unblocked');

        return response()->json(['data' => $this->presentUser($user->load('companies:id,name'))]);
    }

    private function presentUser(User $user): array
    {
        return [
            'id' => $user->id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_admin' => (bool) $user->is_admin,
            'is_blocked' => (bool) $user->is_blocked,
            'companies' => $user->companies->map(fn (Company $company) => ['id' => $company->id, 'name' => $company->name])->values(),
            'created_at' => $user->created_at?->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }

    private function perPage(Request $request): int
    {
        return max(1, min(self::PER_PAGE_MAX, $request->integer('per_page', config('jobflow.per_page'))));
    }

    private function text(string $uz, string $ru, string $en): string
    {
        return BankVerification::text($uz, $ru, $en);
    }
}
