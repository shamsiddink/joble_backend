<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\BankRequest;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMember;
use App\Services\AuditLogger;
use App\Services\TeamInvitations;
use App\Support\BankVerification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Подключение банков в админке сайта: заявки с сайта, приглашения в команды и сами команды.
 * Банк подключает администратор площадки — приглашает владельца, владелец приглашает сотрудников
 * (правила приглашений — App\Services\TeamInvitations).
 */
class BankConnectionController extends Controller
{
    private const REQUEST_STATUSES = ['new', 'in_progress', 'connected', 'rejected'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TeamInvitations $invitations,
    ) {}

    // ---------- Заявки на подключение ----------

    /** ?status=open|new|in_progress|connected|rejected|all (open = новые и в работе) &q= */
    public function requests(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in([...self::REQUEST_STATUSES, 'open', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $request->query('status', 'open');

        $page = BankRequest::query()
            ->when($status === 'open', fn (Builder $q) => $q->whereIn('status', ['new', 'in_progress']))
            ->when(in_array($status, self::REQUEST_STATUSES, true), fn (Builder $q) => $q->where('status', $status))
            ->when($request->query('q'), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('organization', 'ilike', $this->like($term))
                ->orWhere('contact_name', 'ilike', $this->like($term))
                ->orWhere('email', 'ilike', $this->like($term))
                ->orWhere('phone', 'ilike', $this->like($term))))
            ->latest('id')
            ->paginate($this->perPage($request));

        // Есть ли уже карточка этого банка на площадке и кто в её команде — чтобы сразу было видно, кого приглашать
        $slugs = collect($page->items())->pluck('bank_slug')->filter()->unique();
        $banks = Bank::whereIn('slug', $slugs)->get(['id', 'slug', 'full_name'])->keyBy('slug');
        $companies = Company::whereIn('bank_id', $banks->pluck('id'))->withCount('members')->orderBy('id')->get()->unique('bank_id')->keyBy('bank_id');

        return $this->paged($page, fn (BankRequest $item) => [
            'id' => $item->id,
            'bank_key' => $item->bank_slug,
            'bank_name' => $banks[$item->bank_slug]->full_name ?? null,
            'organization' => $item->organization,
            'contact_name' => $item->contact_name,
            'position' => $item->position,
            'email' => $item->email,
            'phone' => $item->phone,
            'note' => $item->note,
            'status' => $item->status,
            'admin_note' => $item->admin_note,
            'created_at' => $item->created_at?->toIso8601String(),
            'company' => ($company = $companies[$banks[$item->bank_slug]->id ?? 0] ?? null) ? [
                'id' => $company->id,
                'name' => $company->name,
                'is_verified' => $company->verified_at !== null,
                'members_count' => (int) $company->members_count,
            ] : null,
        ], ['counts' => $this->requestCounts()]);
    }

    public function updateRequest(Request $request, BankRequest $bankRequest): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::REQUEST_STATUSES)],
            'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $bankRequest->fill($data)->save();
        $this->audit->log($request->user(), $bankRequest, 'updated', $data);

        return response()->json(['data' => ['id' => $bankRequest->id, 'status' => $bankRequest->status, 'admin_note' => $bankRequest->admin_note]]);
    }

    public function destroyRequest(Request $request, BankRequest $bankRequest): Response
    {
        $this->audit->log($request->user(), $bankRequest, 'deleted', $bankRequest->only(['organization', 'email']));
        $bankRequest->delete();

        return response()->noContent();
    }

    // ---------- Приглашения ----------

    /** ?status=pending|accepted|revoked|expired|all &q= &company_id= */
    public function invitationList(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'accepted', 'revoked', 'expired', 'all'])],
            'q' => ['nullable', 'string', 'max:100'],
            'company_id' => ['nullable', 'integer'],
        ]);
        $status = $request->query('status', 'pending');

        $page = CompanyInvitation::query()
            ->with(['company:id,name,bank_id', 'inviter:id,full_name,email'])
            ->when($status === 'pending', fn (Builder $q) => $q->pending())
            ->when($status === 'accepted', fn (Builder $q) => $q->whereNotNull('accepted_at'))
            ->when($status === 'revoked', fn (Builder $q) => $q->whereNull('accepted_at')->whereNotNull('revoked_at'))
            ->when($status === 'expired', fn (Builder $q) => $q->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '<=', now()))
            ->when($request->query('company_id'), fn (Builder $q, $id) => $q->where('company_id', $id))
            ->when($request->query('q'), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('email', 'ilike', $this->like($term))
                ->orWhereHas('company', fn (Builder $c) => $c->where('name', 'ilike', $this->like($term)))))
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paged($page, fn (CompanyInvitation $item) => $this->presentInvitation($item));
    }

    /**
     * Пригласить человека в команду банка. Банк — существующая компания (company_id)
     * или банк из справочника (bank_key): если его карточки на площадке ещё нет, она создаётся.
     * Ссылку отдаём один раз — её можно передать лично, письмо тоже уходит.
     */
    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'bank_key' => ['nullable', 'required_without_all:company_id,company_name', Rule::exists('banks', 'slug')],
            'company_name' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::enum(CompanyRole::class)],
            'bank_request_id' => ['nullable', 'integer', Rule::exists('bank_requests', 'id')],
        ], [
            'bank_key.required_without_all' => BankVerification::text('Bankni tanlang.', 'Выберите банк.', 'Choose a bank.'),
            'bank_key.exists' => BankVerification::text('Bunday bank roʻyxatda yoʻq.', 'Такого банка нет в справочнике.', 'No such bank in the directory.'),
            'email.*' => BankVerification::text('Pochta manzilini toʻgʻri kiriting.', 'Укажите правильный адрес почты.', 'Enter a valid email address.'),
            'role.*' => BankVerification::text('Rolni tanlang.', 'Выберите роль.', 'Choose a role.'),
        ]);

        $company = $this->resolveCompany($data, $request);
        [$invitation, $url] = $this->invitations->invite($company, $data['email'], CompanyRole::from($data['role']), $request->user());

        // Пригласили по заявке с сайта — заявка уходит «в работу» с пометкой
        if ($bankRequest = BankRequest::find($data['bank_request_id'] ?? 0)) {
            $note = trim(($bankRequest->admin_note ? $bankRequest->admin_note."\n" : '')
                .now()->timezone('Asia/Tashkent')->format('d.m.Y H:i').": приглашение отправлено на {$invitation->email}");
            $bankRequest->forceFill([
                'status' => $bankRequest->status === 'new' ? 'in_progress' : $bankRequest->status,
                'admin_note' => $note,
            ])->save();
        }

        return response()->json([
            'data' => $this->presentInvitation($invitation->load(['company:id,name,bank_id', 'inviter:id,full_name,email'])),
            'url' => $url,
        ], 201);
    }

    public function revoke(Request $request, CompanyInvitation $invitation): JsonResponse
    {
        if ($invitation->status !== 'pending') {
            throw ValidationException::withMessages(['invitation' => [BankVerification::text(
                'Bu taklifnoma endi amal qilmaydi.',
                'Это приглашение уже не действует.',
                'This invitation is no longer active.',
            )]]);
        }
        $this->invitations->revoke($invitation, $request->user());

        return response()->json(['data' => $this->presentInvitation($invitation->refresh()->load(['company:id,name,bank_id', 'inviter:id,full_name,email']))]);
    }

    // ---------- Команды банков ----------

    /** ?q= (имя, почта, банк) &company_id= &role= */
    public function members(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'company_id' => ['nullable', 'integer'],
            'role' => ['nullable', Rule::enum(CompanyRole::class)],
        ]);

        $page = CompanyMember::query()
            ->with(['company:id,name,bank_id,verified_at,seats_limit', 'user:id,full_name,email,phone,is_blocked,last_login_at'])
            ->whereHas('user')
            ->when($request->query('company_id'), fn (Builder $q, $id) => $q->where('company_id', $id))
            ->when($request->query('role'), fn (Builder $q, string $role) => $q->where('role', $role))
            ->when($request->query('q'), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->whereHas('user', fn (Builder $u) => $u->where('email', 'ilike', $this->like($term))->orWhere('full_name', 'ilike', $this->like($term)))
                ->orWhereHas('company', fn (Builder $c) => $c->where('name', 'ilike', $this->like($term)))))
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request));

        return $this->paged($page, fn (CompanyMember $member) => $this->presentMember($member));
    }

    public function updateMember(Request $request, CompanyMember $member): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::enum(CompanyRole::class)]], [
            'role.*' => BankVerification::text('Rolni tanlang.', 'Выберите роль.', 'Choose a role.'),
        ]);
        $role = CompanyRole::from($data['role']);

        // Без владельца банк остаётся без управления командой: сначала назначьте другого владельца
        if ($member->role === CompanyRole::Owner && $role !== CompanyRole::Owner
            && CompanyMember::where('company_id', $member->company_id)->where('role', CompanyRole::Owner->value)->count() < 2) {
            throw ValidationException::withMessages(['role' => [BankVerification::text(
                'Bu bankning yagona egasi. Avval boshqa xodimni ega qiling.',
                'Это единственный владелец банка. Сначала сделайте владельцем другого сотрудника.',
                'This is the bank\'s only owner. Make someone else an owner first.',
            )]]);
        }

        $before = $member->role->value;
        CompanyMember::whereKey($member->id)->update(['role' => $role->value]);
        $member->refresh();
        $this->audit->log($request->user(), $member->company, 'member_role_changed', ['user_id' => $member->user_id, 'from' => $before, 'to' => $role->value, 'by' => 'platform_admin']);

        return response()->json(['data' => $this->presentMember($member->load(['company', 'user']))]);
    }

    /** Убрать из команды: доступ к откликам и резюме банка закрывается сразу, аккаунт остаётся */
    public function removeMember(Request $request, CompanyMember $member): Response
    {
        $this->audit->log($request->user(), $member->company, 'member_removed', ['user_id' => $member->user_id, 'by' => 'platform_admin']);
        CompanyMember::whereKey($member->id)->delete();

        return response()->noContent();
    }

    /** Лимит мест в команде банка (участники + ожидающие приглашения) */
    public function seats(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate(['seats_limit' => ['required', 'integer', 'min:1', 'max:500']], [
            'seats_limit.*' => BankVerification::text('1 dan 500 gacha son kiriting.', 'Мест в команде — число от 1 до 500.', 'Seats must be a number from 1 to 500.'),
        ]);

        $before = $company->seats_limit;
        $company->forceFill(['seats_limit' => $data['seats_limit']])->save();
        $this->audit->log($request->user(), $company, 'seats_changed', ['from' => $before, 'to' => $company->seats_limit]);

        return response()->json(['data' => $this->invitations->seats($company)]);
    }

    // ---------- Вспомогательное ----------

    /** Компания для приглашения: выбранная, банк из справочника (найти или создать) или новая по названию */
    private function resolveCompany(array $data, Request $request): Company
    {
        if (! empty($data['company_id'])) {
            return Company::findOrFail($data['company_id']);
        }

        $bank = ! empty($data['bank_key']) ? Bank::where('slug', $data['bank_key'])->first() : null;
        if ($bank) {
            // Карточка банка уже есть: привязана к справочнику или заведена раньше с тем же slug, но без привязки
            $existing = Company::where('bank_id', $bank->id)->orderBy('id')->first()
                ?? Company::whereNull('bank_id')->where('slug', $bank->slug)->first();
            if ($existing) {
                if ($existing->bank_id === null) {
                    $existing->forceFill(['bank_id' => $bank->id])->save();
                }

                return $existing;
            }
        }

        $name = $bank?->full_name ?? trim((string) ($data['company_name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['bank_key' => [BankVerification::text('Bankni tanlang.', 'Выберите банк.', 'Choose a bank.')]]);
        }

        return DB::transaction(function () use ($bank, $name, $request) {
            $company = new Company(['name' => $name, 'website' => $bank?->website]);
            $company->forceFill([
                'slug' => $this->uniqueSlug($bank?->slug ?? $name),
                'bank_id' => $bank?->id,
                'status' => CompanyStatus::Pending,
            ])->save();
            $this->audit->log($request->user(), $company, 'created', ['by' => 'platform_admin']);

            return $company;
        });
    }

    private function uniqueSlug(string $base): string
    {
        $base = Str::limit(Str::slug($base), 70, '') ?: 'company';
        $slug = $base;
        for ($i = 2; Company::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    private function presentInvitation(CompanyInvitation $item): array
    {
        return [
            'id' => $item->id,
            'email' => $item->email,
            'role' => $item->role->value,
            'status' => $item->status,
            'company' => $item->company ? ['id' => $item->company->id, 'name' => $item->company->name, 'bank_key' => Bank::slugById($item->company->bank_id)] : null,
            'invited_by' => $item->inviter ? ['name' => $item->inviter->full_name, 'email' => $item->inviter->email] : null,
            'created_at' => $item->created_at?->toIso8601String(),
            'expires_at' => $item->expires_at?->toIso8601String(),
            'accepted_at' => $item->accepted_at?->toIso8601String(),
        ];
    }

    private function presentMember(CompanyMember $member): array
    {
        $company = $member->company;

        return [
            'id' => $member->id,
            'role' => $member->role->value,
            'created_at' => $member->created_at?->toIso8601String(),
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'bank_key' => Bank::slugById($company->bank_id),
                'is_verified' => $company->verified_at !== null,
            ] : null,
            'user' => $member->user ? [
                'id' => $member->user->id,
                'full_name' => $member->user->full_name,
                'email' => $member->user->email,
                'phone' => $member->user->phone,
                'is_blocked' => (bool) $member->user->is_blocked,
                'last_login_at' => $member->user->last_login_at?->toIso8601String(),
            ] : null,
        ];
    }

    private function requestCounts(): array
    {
        $counts = BankRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(self::REQUEST_STATUSES)->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])->all();
    }

    private function paged(LengthAwarePaginator $page, callable $present, array $meta = []): JsonResponse
    {
        return response()->json([
            'data' => collect($page->items())->map($present)->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), ...$meta],
        ]);
    }

    private function like(string $term): string
    {
        return '%'.addcslashes(trim($term), '%_\\').'%';
    }

    private function perPage(Request $request): int
    {
        return max(1, min(100, $request->integer('per_page', config('jobflow.per_page'))));
    }
}
