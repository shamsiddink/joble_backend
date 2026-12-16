<?php

namespace App\Admin;

use App\Enums\CompanyRole;
use App\Enums\OfferStatus;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\CompanyVerification;
use App\Models\Offer;
use App\Models\User;
use App\Models\VerifiedEmailDomain;
use App\Services\FileStorage;
use App\Services\OfferIndexer;
use App\Services\TeamInvitations;
use App\Support\BankVerification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Общая логика разделов админки по описаниям из AdminRegistry: поиск и фильтры списка,
 * проверка и сохранение формы, действия над записью. Ей пользуются обе админки —
 * Blade на :8080 (Admin\ResourceController) и JSON API для /admin на сайте (Api\V1\Admin\ResourceApiController).
 */
class ResourceManager
{
    public function __construct(
        private readonly FileStorage $files,
        private readonly OfferIndexer $indexer,
    ) {}

    /** Список раздела: поиск ?q=, фильтры из описания раздела, счётчики, порядок */
    public function listQuery(AdminResource $definition, Request $request): Builder
    {
        $query = $definition->query();

        $term = trim((string) $request->query('q'));
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            if ($definition->key === 'company-members') {
                // Имя и почта лежат в users, название банка — в companies
                $query->where(fn ($builder) => $builder
                    ->whereHas('user', fn ($user) => $user->where('email', 'ILIKE', $like)->orWhere('full_name', 'ILIKE', $like))
                    ->orWhereHas('company', fn ($company) => $company->where('name', 'ILIKE', $like)));
            } else {
                $query->where(function ($builder) use ($definition, $like) {
                    foreach ($definition->searchable as $column) {
                        // Переводимые поля (jsonb) ищем по тексту всех языков
                        $builder->orWhereRaw('CAST('.$builder->getModel()->qualifyColumn($column).' AS TEXT) ILIKE ?', [$like]);
                    }
                });
            }
        }

        foreach ($definition->filters as $parameter => $column) {
            if ($request->filled($parameter)) {
                $query->where($column, $request->query($parameter));
            }
        }

        // Счётчики вакансий в списках банков и компаний
        if (in_array($definition->key, ['banks', 'companies'], true)) {
            $query->withCount(['offers as offers_count' => fn ($sub) => $sub->where('status', OfferStatus::Published)]);
        }
        if ($definition->key === 'companies') {
            $query->withCount('members');
        }

        return $query->orderBy($definition->orderBy, $definition->orderDirection)->orderByDesc($query->getModel()->getQualifiedKeyName());
    }

    /**
     * Проверка формы: общие правила по типам полей + особые правила разделов.
     * Сообщения — без названия поля: их показывают прямо под полем.
     */
    public function validate(Request $request, AdminResource $definition, Model $record, bool $labelled = false): void
    {
        $rules = [];
        $messages = [];
        $table = $record->getTable();
        $mustFill = $this->mustFill($table);
        $lengths = $this->columnLengths($table);
        $tooLong = [];

        foreach ($definition->fields as $field) {
            $name = $field['name'];
            $required = (bool) ($field['required'] ?? false) || in_array($name, $mustFill, true);

            $fieldRules = match ($field['type']) {
                'boolean', 'file', 'translations', 'list' => null,
                'number' => ['integer', 'min:0', 'max:2147483647'],
                'relation' => [Rule::exists((new $field['relation'])->getTable(), (new $field['relation'])->getKeyName())],
                'select' => [Rule::in(array_map('strval', array_keys($field['options'] ?? [])))],
                'color' => ['regex:/^#[0-9a-fA-F]{6}$/'],
                'datetime' => ['date'],
                'textarea' => ['string', 'max:20000'],
                default => ['string', 'max:255'],
            };
            if ($fieldRules === null) {
                continue;
            }

            // Текст не длиннее колонки в базе: иначе вместо ошибки у поля — ошибка сервера
            if (in_array($field['type'], ['text', 'textarea'], true) && isset($lengths[$name])) {
                $limit = min($lengths[$name], $field['type'] === 'textarea' ? 20000 : 255);
                $fieldRules = [...array_filter($fieldRules, fn ($rule) => ! (is_string($rule) && str_starts_with($rule, 'max:'))), "max:{$limit}"];
                $tooLong[$name] = $limit;
            }

            // slug, код тарифа и почта — уникальны в своей таблице
            if (in_array($name, ['slug', 'code', 'email'], true)) {
                $fieldRules[] = Rule::unique($table, $name)->ignore($record->getKey(), $record->getKeyName());
            }

            $rules[$name] = [$required ? 'required' : 'nullable', ...$fieldRules];
        }

        $messages = [
            '*.required' => BankVerification::text('Toʻldiring.', 'Заполните поле.', 'This field is required.'),
            '*.integer' => BankVerification::text('Butun son kiriting.', 'Нужно целое число.', 'Enter a whole number.'),
            '*.min' => BankVerification::text('Qiymat juda kichik.', 'Слишком маленькое значение.', 'The value is too small.'),
            '*.max' => BankVerification::text('Qiymat juda katta yoki matn juda uzun.', 'Слишком большое значение или длинный текст.', 'The value is too large or too long.'),
            '*.exists' => BankVerification::text('Roʻyxatdan tanlang.', 'Выберите из списка.', 'Choose from the list.'),
            '*.in' => BankVerification::text('Roʻyxatdan tanlang.', 'Выберите из списка.', 'Choose from the list.'),
            '*.regex' => BankVerification::text('Rangni #RRGGBB koʻrinishida kiriting.', 'Цвет — в виде #RRGGBB.', 'Use the #RRGGBB format.'),
            '*.date' => BankVerification::text('Sanani toʻgʻri kiriting.', 'Укажите правильную дату.', 'Enter a valid date.'),
            '*.unique' => BankVerification::text('Bunday qiymat allaqachon bor.', 'Такое значение уже есть.', 'This value is already taken.'),
            '*.string' => BankVerification::text('Matn kiriting.', 'Нужен текст.', 'Enter text.'),
        ];
        // Точные тексты про длину — впереди: валидатор берёт первое подходящее сообщение, а «*.max» общее
        $lengthMessages = [];
        foreach ($tooLong as $name => $limit) {
            $lengthMessages["{$name}.max"] = BankVerification::text(
                "{$limit} belgidan oshmasin.",
                "Не длиннее {$limit} символов.",
                "No more than {$limit} characters.",
            );
        }
        $messages = [...$lengthMessages, ...$messages];

        // Не дать администратору случайно отнять права или заблокировать самого себя.
        // Флажки формы приходят, только когда отмечены: нет is_admin — значит, права снимают
        if ($record instanceof User && $record->exists && $record->is($request->user())
            && (! $request->boolean('is_admin') || $request->boolean('is_blocked'))) {
            throw ValidationException::withMessages(['is_admin' => [BankVerification::text(
                'Oʻzingizdan admin huquqini olib yoki oʻzingizni bloklab boʻlmaydi.',
                'Нельзя снять права администратора с себя или заблокировать себя.',
                'You cannot remove your own admin rights or block yourself.',
            )]]);
        }

        // Официальный домен банка: правильный формат и без повторов
        if ($record instanceof VerifiedEmailDomain) {
            $request->merge(['domain' => VerifiedEmailDomain::normalize((string) $request->input('domain'))]);
            $rules['bank_slug'] = ['required', Rule::exists('banks', 'slug')];
            $rules['domain'] = ['required', 'max:120', 'regex:/^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/', Rule::unique('verified_email_domains', 'domain')->ignore($record->id)];
            $messages['domain.regex'] = BankVerification::text('Faqat domenni yozing, masalan kapitalbank.uz', 'Укажите только домен, например kapitalbank.uz', 'Enter just the domain, e.g. kapitalbank.uz');
            $messages['domain.unique'] = BankVerification::text('Bu domen allaqachon qoʻshilgan.', 'Этот домен уже добавлен.', 'This domain has already been added.');
        }

        // Роль участника команды банка
        if ($record instanceof CompanyMember) {
            $rules['role'] = ['required', Rule::enum(CompanyRole::class)];
        }

        // Лимит мест в команде банка
        if ($record instanceof Company) {
            $rules['seats_limit'] = ['required', 'integer', 'min:1', 'max:500'];
            $messages['seats_limit.*'] = BankVerification::text('1 dan 500 gacha son kiriting.', 'Мест в команде — число от 1 до 500.', 'Seats must be a number from 1 to 500.');
        }

        // Контакт рекрутера в вакансии: тот же формат, что в API кабинета
        if ($record instanceof Offer) {
            $request->merge([
                'recruiter_phone' => Offer::normalizePhone($request->input('recruiter_phone')),
                'recruiter_telegram' => Offer::normalizeTelegram($request->input('recruiter_telegram')),
            ]);
            $rules['recruiter_name'] = ['nullable', 'string', 'max:150'];
            $rules['recruiter_phone'] = ['nullable', 'regex:/^\+998\d{9}$/'];
            $rules['recruiter_telegram'] = ['nullable', 'regex:/^[A-Za-z0-9_]{5,32}$/'];
            $messages['recruiter_phone.regex'] = BankVerification::text('Telefon +998 XX XXX XX XX koʻrinishida boʻlsin.', 'Телефон рекрутера — в формате +998 XX XXX XX XX', 'Phone must look like +998 XX XXX XX XX');
            $messages['recruiter_telegram.regex'] = BankVerification::text('Telegram — 5–32 ta lotin harfi, raqam yoki _', 'Telegram рекрутера — 5–32 латинские буквы, цифры или _', 'Telegram — 5–32 Latin letters, digits or _');
        }

        // В :8080 ошибка показывается одна, вверху страницы — добавляем к ней название поля
        if ($labelled) {
            $labels = collect($definition->fields)->pluck('label', 'name');
            $validator = validator($request->all(), $rules, $messages);
            if ($validator->fails()) {
                throw ValidationException::withMessages(collect($validator->errors()->messages())
                    ->map(fn (array $list, string $field) => array_map(fn (string $text) => $labels->has($field) ? "«{$labels[$field]}»: {$text}" : $text, $list))
                    ->all());
            }

            return;
        }

        $request->validate($rules, $messages);
    }

    /**
     * Колонки, которые база не даст оставить пустыми: NOT NULL без значения по умолчанию.
     * Такие поля формы обязательны, даже если в описании раздела это не отмечено.
     *
     * @return list<string>
     */
    public function mustFill(string $table): array
    {
        return collect(Schema::getColumns($table))
            ->filter(fn (array $column) => ! $column['nullable'] && $column['default'] === null && ! ($column['auto_increment'] ?? false))
            ->pluck('name')
            ->all();
    }

    /** Длина строковых колонок таблицы: ['code' => 20, …] — из varchar(N) / character varying(N) */
    public function columnLengths(string $table): array
    {
        return collect(Schema::getColumns($table))
            ->mapWithKeys(fn (array $column) => preg_match('/(?:varchar|character varying)\((\d+)\)/i', (string) $column['type'], $match)
                ? [$column['name'] => (int) $match[1]]
                : [])
            ->all();
    }

    /** Поля формы с пометкой «обязательно» — из описания раздела и из схемы базы */
    public function requiredFields(AdminResource $definition): array
    {
        $mustFill = $this->mustFill((new $definition->model)->getTable());

        return collect($definition->fields)
            ->filter(fn (array $field) => ! in_array($field['type'], ['boolean', 'file', 'list', 'translations'], true)
                && (($field['required'] ?? false) || in_array($field['name'], $mustFill, true)))
            ->pluck('name')
            ->all();
    }

    /**
     * Заполнение и сохранение записи по описанию полей: файлы, переводы, списки, флажки.
     * $timezone — в каком поясе пришли дата и время из формы (сайт шлёт ташкентское время;
     * админка :8080 исторически показывает и принимает время как есть).
     */
    public function fill(Request $request, AdminResource $definition, Model $record, ?string $timezone = null, bool $labelled = false): void
    {
        $this->validate($request, $definition, $record, $labelled);

        // Какие колонки принимают NULL — пустое поле формы не должно ломать NOT NULL со значением по умолчанию
        $nullable = collect(Schema::getColumns($record->getTable()))->pluck('nullable', 'name');
        $wasBlocked = $record instanceof User ? (bool) $record->is_blocked : null;

        foreach ($definition->fields as $field) {
            $name = $field['name'];

            switch ($field['type']) {
                case 'file':
                    if ($file = $request->file($name)) {
                        $request->validate([$name => ['file', 'max:'.config('jobflow.logo_max_kb'), 'mimes:png,jpg,jpeg,webp,svg']], [
                            "{$name}.*" => BankVerification::text(
                                'PNG, JPG, WEBP yoki SVG, '.(int) (config('jobflow.logo_max_kb') / 1024).' MB gacha.',
                                'PNG, JPG, WEBP или SVG до '.(int) (config('jobflow.logo_max_kb') / 1024).' МБ.',
                                'PNG, JPG, WEBP or SVG up to '.(int) (config('jobflow.logo_max_kb') / 1024).' MB.',
                            ),
                        ]);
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
                    if ($field['type'] === 'datetime' && $timezone) {
                        $value = Carbon::parse($value, $timezone)->utc();
                    }
                    $record->{$name} = $value;
            }
        }

        $record->save();

        // Заблокировали через форму — все сессии человека закрываются сразу, как кнопкой «Заблокировать»
        if ($record instanceof User && $record->is_blocked && $wasBlocked === false) {
            $record->tokens()->delete();
        }

        // Зарплаты и поисковый вектор вакансии зависят от изменённых полей
        if ($record instanceof Offer) {
            // Флаг «в топе» — индексируемая копия featured_until для сортировки ленты (как в OfferWriter)
            if ($record->is_featured !== $record->isFeatured()) {
                $record->forceFill(['is_featured' => $record->isFeatured()])->save();
            }
            $this->indexer->refresh($record->id);
        }
    }

    /** Кнопки раздела: модерация вакансий, проверка и блокировка компаний, решения по заявкам, отзыв приглашения */
    public function action(Request $request, AdminResource $definition, Model $record, string $action): void
    {
        abort_unless(array_key_exists($action, $definition->actions), 404);

        match ($definition->key) {
            'offers' => $this->offerAction($record, $action),
            'companies' => $action === 'verify'
                // Подтверждает банк и закрывает его открытые заявки на проверку
                ? BankVerification::markVerified($record, $request->user())
                : $record->forceFill(['status' => 'blocked'])->save(),
            'company-verifications' => $this->verificationAction($request, $record, $action),
            'company-invitations' => app(TeamInvitations::class)->revoke($record, $request->user()),
            default => abort(404),
        };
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
}
