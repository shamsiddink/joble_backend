<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminRegistry;
use App\Admin\AdminResource;
use App\Enums\CompanyRole;
use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\CompanyVerification;
use App\Models\Offer;
use App\Models\VerifiedEmailDomain;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\OfferIndexer;
use App\Services\TeamInvitations;
use App\Support\BankVerification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Один контроллер на все разделы: список, форма, сохранение, удаление и действия.
 * Состав полей берётся из AdminRegistry.
 */
class ResourceController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FileStorage $files,
        private readonly OfferIndexer $indexer,
    ) {}

    public function index(Request $request, string $resource): View
    {
        $definition = AdminRegistry::find($resource);
        $query = $definition->query();

        $term = trim((string) $request->query('q'));
        if ($term !== '' && $resource === 'company-members') {
            // Имя и почта лежат в users, название банка — в companies
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($builder) => $builder
                ->whereHas('user', fn ($user) => $user->where('email', 'ILIKE', $like)->orWhere('full_name', 'ILIKE', $like))
                ->orWhereHas('company', fn ($company) => $company->where('name', 'ILIKE', $like)));
        } elseif ($term !== '') {
            $query->where(function ($builder) use ($definition, $term) {
                foreach ($definition->searchable as $column) {
                    $builder->orWhere($column, 'ILIKE', '%'.addcslashes($term, '%_\\').'%');
                }
            });
        }

        foreach ($definition->filters as $parameter => $column) {
            if ($request->filled($parameter)) {
                $query->where($column, $request->query($parameter));
            }
        }

        // Счётчики вакансий в списках банков и компаний
        if (in_array($resource, ['banks', 'companies'], true)) {
            $query->withCount(['offers as offers_count' => fn ($sub) => $sub->where('status', OfferStatus::Published)]);
        }
        if ($resource === 'companies') {
            $query->withCount('members');
        }

        return view('admin.index', [
            'definition' => $definition,
            'records' => $query->orderBy($definition->orderBy, $definition->orderDirection)
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    public function create(string $resource): View
    {
        $definition = AdminRegistry::find($resource);
        abort_unless($definition->canCreate, 403);

        return view('admin.form', ['definition' => $definition, 'record' => new $definition->model]);
    }

    public function edit(string $resource, string $id): View
    {
        $definition = AdminRegistry::find($resource);

        return view('admin.form', ['definition' => $definition, 'record' => $definition->model::findOrFail($id)]);
    }

    public function store(Request $request, string $resource): RedirectResponse
    {
        $definition = AdminRegistry::find($resource);
        abort_unless($definition->canCreate, 403);

        if ($resource === 'company-invitations') {
            return $this->inviteToCompany($request);
        }

        $record = new $definition->model;
        $this->fill($request, $definition, $record);
        $this->audit->log($request->user(), $record, 'admin.created');

        return redirect()
            ->route('admin.resource.edit', [$resource, (string) $record->getKey()])
            ->with('status', 'Запись создана');
    }

    public function update(Request $request, string $resource, string $id): RedirectResponse
    {
        $definition = AdminRegistry::find($resource);
        abort_unless($definition->canEdit, 403);

        $record = $definition->model::findOrFail($id);
        $this->fill($request, $definition, $record);
        $this->audit->log($request->user(), $record, 'admin.updated');

        return back()->with('status', 'Сохранено');
    }

    public function destroy(Request $request, string $resource, string $id): RedirectResponse
    {
        $definition = AdminRegistry::find($resource);
        abort_unless($definition->canDelete, 403);

        $record = $definition->model::findOrFail($id);
        $this->audit->log($request->user(), $record, 'admin.deleted');

        // Убрали человека из команды банка: запись и в журнале самой компании
        if ($record instanceof CompanyMember) {
            $this->audit->log($request->user(), $record->company, 'member_removed', ['user_id' => $record->user_id, 'by' => 'platform_admin']);
            $record->delete();

            return redirect()->route('admin.resource.index', [$resource, 'company_id' => $record->company_id])
                ->with('status', 'Сотрудник убран из команды. Доступ к откликам и резюме этого банка у него закрыт сразу.');
        }

        $record->delete();

        return redirect()->route('admin.resource.index', $resource)->with('status', 'Удалено');
    }

    /** Кнопки в списке: модерация вакансий, проверка и блокировка компаний. */
    public function action(Request $request, string $resource, string $id, string $action): Response
    {
        $definition = AdminRegistry::find($resource);
        abort_unless(array_key_exists($action, $definition->actions), 404);
        // Админка на русском: сообщения проверок (например, «банк не подтверждён») — тоже по-русски
        app()->setLocale('ru');

        $record = $definition->model::findOrFail($id);

        // Документ из ручной заявки — скачивание с приватного диска, без записи в журнал действий
        if ($resource === 'company-verifications' && $action === 'document') {
            abort_unless($record->document_path && Storage::disk('local')->exists($record->document_path), 404, 'К заявке не приложен документ.');

            return Storage::disk('local')->download($record->document_path);
        }

        try {
            match ($resource) {
                'offers' => $this->offerAction($record, $action),
                'companies' => $action === 'verify'
                    // Подтверждает банк и закрывает его открытые заявки на проверку
                    ? BankVerification::markVerified($record, $request->user())
                    : $record->forceFill(['status' => 'blocked'])->save(),
                'company-verifications' => $this->verificationAction($request, $record, $action),
                'company-invitations' => app(TeamInvitations::class)->revoke($record, $request->user()),
                default => abort(404),
            };
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $this->audit->log($request->user(), $record, "admin.{$action}");

        return back()->with('status', $definition->actions[$action].' — готово');
    }

    /**
     * Приглашение от администратора площадки: так банк подключается к площадке.
     * Письмо уходит на указанную почту; ссылку показываем и здесь — её можно передать лично.
     */
    private function inviteToCompany(Request $request): RedirectResponse
    {
        app()->setLocale('ru');
        $data = $request->validate([
            'company_id' => ['required', Rule::exists('companies', 'id')],
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', Rule::enum(CompanyRole::class)],
        ], [
            'company_id.*' => 'Выберите банк.',
            'email.*' => 'Укажите правильный адрес почты.',
            'role.*' => 'Выберите роль.',
        ]);

        try {
            [$invitation, $url] = app(TeamInvitations::class)->invite(
                Company::findOrFail($data['company_id']),
                $data['email'],
                CompanyRole::from($data['role']),
                $request->user(),
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        $this->audit->log($request->user(), $invitation, 'admin.created');

        return redirect()
            ->route('admin.resource.index', 'company-invitations')
            ->with('status', "Приглашение отправлено на {$invitation->email}. Ссылка (показывается один раз): {$url}");
    }

    /** Заявка на подтверждение банка: подтвердить (банк становится проверенным) или отклонить с причиной */
    private function verificationAction(Request $request, CompanyVerification $verification, string $action): void
    {
        if (! in_array($verification->status, [CompanyVerification::PENDING_REVIEW, CompanyVerification::PENDING_CODE], true)) {
            throw ValidationException::withMessages(['status' => ['По этой заявке уже принято решение.']]);
        }

        if ($action === 'approve') {
            BankVerification::markVerified($verification->company, $request->user(), $verification->review_note);

            return;
        }

        if (blank($verification->review_note)) {
            throw ValidationException::withMessages(['review_note' => [
                'Сначала напишите причину отказа: «Править» → «Комментарий модератора» → «Сохранить», затем нажмите «Отклонить».',
            ]]);
        }

        $verification->forceFill([
            'status' => CompanyVerification::REJECTED,
            'code_hash' => null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();
    }

    private function offerAction(Offer $offer, string $action): void
    {
        // Публикуются только вакансии подтверждённого банка
        if ($action === 'approve') {
            BankVerification::assertCanPublish($offer->company);
        }

        $offer->forceFill(match ($action) {
            'approve' => [
                'status' => OfferStatus::Published,
                'published_at' => $offer->published_at ?? now(),
                'expires_at' => $offer->expires_at ?? now()->addDays(config('jobflow.offer_ttl_days')),
                'rejection_reason' => null,
            ],
            'reject' => ['status' => OfferStatus::Rejected],
            'pause' => ['status' => OfferStatus::Paused],
            'close' => ['status' => OfferStatus::Closed],
        })->save();
    }

    /** Заполнение модели по описанию полей: файлы, переводы, списки и флажки. */
    private function fill(Request $request, AdminResource $definition, Model $record): void
    {
        // Какие колонки принимают NULL — пустое поле формы не должно ломать NOT NULL со значением по умолчанию
        $nullable = collect(Schema::getColumns($record->getTable()))->pluck('nullable', 'name');

        // Официальный домен банка: правильный формат и без повторов (иначе ошибка БД)
        if ($record instanceof VerifiedEmailDomain) {
            $request->merge(['domain' => VerifiedEmailDomain::normalize((string) $request->input('domain'))]);
            $request->validate([
                'bank_slug' => ['required', Rule::exists('banks', 'slug')],
                'domain' => ['required', 'max:120', 'regex:/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/', Rule::unique('verified_email_domains', 'domain')->ignore($record->id)],
            ], ['domain.regex' => 'Укажите только домен, например kapitalbank.uz', 'domain.unique' => 'Этот домен уже добавлен']);
        }

        // Роль участника команды банка
        if ($record instanceof CompanyMember) {
            $request->validate(['role' => ['required', Rule::enum(CompanyRole::class)]], ['role.*' => 'Выберите роль.']);
        }

        // Лимит мест в команде банка
        if ($record instanceof Company) {
            $request->validate(['seats_limit' => ['required', 'integer', 'min:1', 'max:500']], ['seats_limit.*' => 'Мест в команде — число от 1 до 500.']);
        }

        // Контакт рекрутера в вакансии: тот же формат, что в API кабинета
        if ($record instanceof Offer) {
            $request->merge([
                'recruiter_phone' => Offer::normalizePhone($request->input('recruiter_phone')),
                'recruiter_telegram' => Offer::normalizeTelegram($request->input('recruiter_telegram')),
            ]);
            $request->validate([
                'recruiter_name' => ['nullable', 'string', 'max:150'],
                'recruiter_phone' => ['nullable', 'regex:/^\+998\d{9}$/'],
                'recruiter_telegram' => ['nullable', 'regex:/^[A-Za-z0-9_]{5,32}$/'],
                'contact_visibility' => ['nullable', 'in:hidden,applicants,public'],
            ], [
                'recruiter_phone.regex' => 'Телефон рекрутера — в формате +998 XX XXX XX XX',
                'recruiter_telegram.regex' => 'Telegram рекрутера — 5–32 латинские буквы, цифры или _',
            ]);
        }

        foreach ($definition->fields as $field) {
            $name = $field['name'];

            switch ($field['type']) {
                case 'file':
                    if ($file = $request->file($name)) {
                        $request->validate([$name => ['file', 'max:'.config('jobflow.logo_max_kb'), 'mimes:png,jpg,jpeg,webp,svg']]);
                        $record->{$name} = $this->files->store($file, $request->user(), 'logos')->id;
                    }
                    break;

                case 'boolean':
                    $record->{$name} = $request->boolean($name);
                    break;

                case 'list':
                    $record->{$name} = collect(explode(',', (string) $request->input($name)))
                        ->map(fn (string $value) => trim($value))
                        ->filter()
                        ->values()
                        ->all();
                    break;

                case 'translations':
                    $record->{$name} = collect(config('jobflow.locales'))
                        ->mapWithKeys(fn (string $locale) => [$locale => (string) $request->input("{$name}_{$locale}")])
                        ->filter(fn (string $value) => $value !== '')
                        ->all();
                    break;

                default:
                    $value = $request->input($name);
                    if ($value === '' || $value === null) {
                        if ($nullable[$name] ?? true) {
                            $record->{$name} = null;
                        }
                        break;
                    }
                    $record->{$name} = $value;
            }
        }

        $record->save();

        // Зарплаты и поисковый вектор вакансии зависят от изменённых полей
        if ($record instanceof Offer) {
            // Флаг «в топе» — индексируемая копия featured_until для сортировки ленты (как в OfferWriter)
            if ($record->is_featured !== $record->isFeatured()) {
                $record->forceFill(['is_featured' => $record->isFeatured()])->save();
            }
            $this->indexer->refresh($record->id);
        }
    }
}
