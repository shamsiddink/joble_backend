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
use App\Models\Bank;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\OfferIndexer;
use App\Support\BankVerification;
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

        // Банк подключает администратор площадки: он приглашает владельца, владелец — рекрутеров.
        // Иначе кто угодно мог бы назваться банком и получить отклики кандидатов.
        if (! config('jobflow.team.self_registration') && ! $user->is_admin) {
            return response()->json([
                'message' => BankVerification::text(
                    'Bankni platforma administratori ulaydi. Ulanish uchun ariza qoldiring — siz bilan bogʻlanamiz.',
                    'Банк подключает администратор площадки. Оставьте заявку на подключение — мы свяжемся с вами.',
                    'Banks are connected by the platform administrator. Leave a connection request and we will contact you.',
                ),
                'code' => 'invite_only',
            ], 403);
        }

        $bankId = Bank::idBySlug($request->validated('bank_key'));

        // Банк из справочника уже есть на площадке (его вакансии загружены заранее) — без дубля карточки
        if ($bankId) {
            $existing = Company::where('bank_id', $bankId)->orderBy('id')->first();
            if ($existing) {
                return $this->claim($request, $existing);
            }
        }

        $company = DB::transaction(function () use ($request, $user, $bankId) {
            $company = new Company($this->fields($request));
            $company->slug = $request->input('slug') ?: $this->uniqueSlug($request->input('name'));
            $company->bank_id = $bankId;
            $company->status = CompanyStatus::Pending;
            $company->save();
            $company->members()->attach($user->id, ['role' => CompanyRole::Owner->value]);
            $this->audit->log($user, $company, 'created');

            return $company;
        });

        return (new CompanyResource($user->companies()->find($company->id)))->response()->setStatusCode(201);
    }

    /**
     * Первый рекрутер банка забирает уже существующую карточку банка вместо того, чтобы создавать дубль.
     * Если у банка уже есть команда — новый сотрудник должен попросить владельца добавить его.
     * Права на банк подтверждаются заново: карточка уходит в «на проверке», пока её не подтвердит модератор.
     */
    private function claim(CompanyRequest $request, Company $company): JsonResponse
    {
        $user = $request->user();
        abort_if(
            $company->members()->exists(),
            409,
            'Этот банк уже зарегистрирован на площадке. Попросите администратора банка добавить вас в команду.',
        );

        DB::transaction(function () use ($request, $user, $company) {
            $company->fill(collect($this->fields($request))->except('slug')->all());
            $company->forceFill(['status' => CompanyStatus::Pending, 'verified_at' => null])->save();
            $company->members()->attach($user->id, ['role' => CompanyRole::Owner->value]);
            $this->audit->log($user, $company, 'claimed');
        });
        // Название могло поменяться — обновляем поиск по вакансиям банка
        app(OfferIndexer::class)->rebuildSearchForCompany($company->id);

        return (new CompanyResource($this->withRole($request, $company)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Company $company): CompanyResource
    {
        Gate::authorize('view', $company);

        return new CompanyResource($this->withRole($request, $company));
    }

    public function update(CompanyRequest $request, Company $company, OfferIndexer $indexer): CompanyResource
    {
        Gate::authorize('update', $company);

        $company->fill($this->fields($request));

        // Сменили банк из справочника: права на новый банк подтверждаются заново
        if ($request->has('bank_key')) {
            $bankId = Bank::idBySlug($request->validated('bank_key'));
            // При подключении по приглашению привязку к банку меняет только администратор площадки
            abort_if(
                $bankId !== $company->bank_id && ! config('jobflow.team.self_registration') && ! $request->user()->is_admin,
                403,
                BankVerification::text(
                    'Bankni faqat platforma administratori oʻzgartira oladi.',
                    'Сменить банк может только администратор площадки.',
                    'Only the platform administrator can change the bank.',
                ),
            );
            $company->bank_id = $bankId;
            if ($company->isDirty('bank_id')) {
                $company->verified_at = null;
                $company->status = CompanyStatus::Pending;
            }
        }

        $dirty = array_keys($company->getDirty());
        DB::transaction(function () use ($company, $dirty) {
            $company->save();
            // bank_id денормализован в вакансиях (лента банков, счётчики) — переносим вслед за компанией
            if (in_array('bank_id', $dirty, true)) {
                DB::table('offers')->where('company_id', $company->id)->update(['bank_id' => $company->bank_id]);
            }
        });

        if (in_array('name', $dirty, true)) {
            $indexer->rebuildSearchForCompany($company->id);
        }
        if (in_array('bank_id', $dirty, true)) {
            $indexer->refreshCounters();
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
        // Здесь только смена роли участника. Нового человека добавляет приглашение
        // (POST …/invitations): он сам подтверждает его по ссылке из письма на рабочую почту.
        abort_if(
            ! $user->isMemberOf($company) && ! config('jobflow.team.self_registration'),
            422,
            BankVerification::text(
                'Yangi xodimni taklifnoma orqali qoʻshing.',
                'Нового сотрудника добавьте приглашением на рабочую почту.',
                'Add a new member with an invitation to their work email.',
            ),
        );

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

    /** Поля компании из запроса: bank_key в таблице не хранится — он превращается в bank_id */
    private function fields(CompanyRequest $request): array
    {
        return collect($request->validated())->except('bank_key')->all();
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
