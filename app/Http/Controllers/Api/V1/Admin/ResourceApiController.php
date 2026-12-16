<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Admin\AdminRegistry;
use App\Admin\AdminResource;
use App\Admin\AdminView;
use App\Admin\ResourceManager;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Models\Company;
use App\Services\AuditLogger;
use App\Support\BankVerification;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Разделы админки :8080 для /admin на сайте: справочники (банки, категории, навыки, города, тарифы),
 * данные (резюме, отклики, подписки, рабочие пространства) и полное редактирование компаний,
 * вакансий и пользователей. Описание раздела берётся из AdminRegistry, логика — из ResourceManager,
 * так что правила в обеих админках одинаковые.
 */
class ResourceApiController extends Controller
{
    /** Подключение банков ведётся на своих страницах (/admin/bank-requests, invitations, teams, verifications) */
    private const DEDICATED = ['company-invitations', 'company-members', 'bank-requests', 'company-verifications', 'verified-domains'];

    /** Дата и время в формах сайта — по Ташкенту */
    private const TIMEZONE = 'Asia/Tashkent';

    private const GROUPS = [
        'banks' => 'directory', 'categories' => 'directory', 'skills' => 'directory', 'cities' => 'directory', 'plans' => 'directory',
        'resumes' => 'data', 'applications' => 'data', 'subscriptions' => 'data', 'tenants' => 'data',
        'companies' => 'core', 'offers' => 'core', 'users' => 'core',
    ];

    public function __construct(
        private readonly ResourceManager $manager,
        private readonly AuditLogger $audit,
    ) {}

    /** Какие разделы есть: для меню */
    public function index(): JsonResponse
    {
        return response()->json(['data' => collect(AdminRegistry::all())
            ->except(self::DEDICATED)
            ->map(fn (AdminResource $definition) => [
                'key' => $definition->key,
                'title' => $definition->title,
                'group' => self::GROUPS[$definition->key] ?? 'data',
                'can_create' => $definition->canCreate,
            ])->values()]);
    }

    /** Полное описание раздела: колонки, поля формы с вариантами, фильтры, действия */
    public function schema(string $resource): JsonResponse
    {
        $definition = $this->definition($resource);
        $model = new $definition->model;
        $required = $this->manager->requiredFields($definition);

        return response()->json(['data' => [
            'key' => $definition->key,
            'title' => $definition->title,
            'group' => self::GROUPS[$definition->key] ?? 'data',
            'can_create' => $definition->canCreate,
            'can_edit' => $definition->canEdit,
            'can_delete' => $definition->canDelete,
            'searchable' => $definition->searchable !== [],
            'columns' => collect($definition->columns)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
            'fields' => collect($definition->fields)->map(fn (array $field) => array_filter([
                'name' => $field['name'],
                'label' => $field['label'],
                'type' => $field['type'],
                'required' => in_array($field['name'], $required, true),
                'rows' => $field['rows'] ?? null,
                'accept' => $field['accept'] ?? null,
                'options' => match ($field['type']) {
                    'select' => $this->options($field['options'] ?? []),
                    'relation' => $this->options(AdminView::relationOptions($field)),
                    default => null,
                },
            ], fn ($value) => $value !== null))->values(),
            'locales' => config('jobflow.locales'),
            'filters' => collect($definition->filters)->map(fn (string $column, string $parameter) => [
                'key' => $parameter,
                'options' => $this->filterOptions($definition, $model, $column),
            ])->values(),
            'actions' => collect($definition->actions)->except('document')->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
        ]]);
    }

    /** Список: ?q= &<фильтр>= &page= &per_page= */
    public function list(Request $request, string $resource): JsonResponse
    {
        $definition = $this->definition($resource);
        $page = $this->manager->listQuery($definition, $request)
            ->paginate(max(1, min(100, $request->integer('per_page', 30))));

        return response()->json([
            'data' => collect($page->items())->map(fn (Model $record) => [
                'id' => (string) $record->getKey(),
                'label' => $definition->label($record),
                'cells' => collect($definition->columns)->map(fn (string $label, string $column) => $this->cell($record, $column)),
            ]),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Запись для формы: значения полей в том виде, в каком их отправляет форма */
    public function show(string $resource, string $id): JsonResponse
    {
        $definition = $this->definition($resource);

        return response()->json(['data' => $this->present($definition, $definition->model::findOrFail($id))]);
    }

    /** Создание (multipart/form-data — так же, как форма :8080: переводы name_uz/name_ru/name_en, список через запятую) */
    public function store(Request $request, string $resource): JsonResponse
    {
        $definition = $this->definition($resource);
        abort_unless($definition->canCreate, 403);

        $record = new $definition->model;
        $this->manager->fill($request, $definition, $record, self::TIMEZONE);
        $this->audit->log($request->user(), $record, 'admin.created');

        return response()->json(['data' => $this->present($definition, $record->refresh())], 201);
    }

    /** Правка. POST, а не PUT: PHP не разбирает multipart в PUT, а форма может нести файл логотипа */
    public function update(Request $request, string $resource, string $id): JsonResponse
    {
        $definition = $this->definition($resource);
        abort_unless($definition->canEdit, 403);
        $record = $definition->model::findOrFail($id);

        $this->manager->fill($request, $definition, $record, self::TIMEZONE);
        $this->audit->log($request->user(), $record, 'admin.updated');

        return response()->json(['data' => $this->present($definition, $record->refresh())]);
    }

    public function destroy(Request $request, string $resource, string $id): Response
    {
        $definition = $this->definition($resource);
        abort_unless($definition->canDelete, 403);
        $record = $definition->model::findOrFail($id);

        try {
            $record->delete();
        } catch (QueryException) {
            // Внешний ключ: на банк ссылаются вакансии, на категорию — навыки и т.п.
            throw ValidationException::withMessages(['record' => [BankVerification::text(
                'Oʻchirib boʻlmaydi: bu yozuvga boshqa maʼlumotlar bogʻlangan. Uni oʻchirish oʻrniga nofaol qiling.',
                'Нельзя удалить: на эту запись ссылаются другие данные. Вместо удаления сделайте её неактивной.',
                'Cannot delete: other data refers to this record. Make it inactive instead.',
            )]]);
        }
        $this->audit->log($request->user(), $record, 'admin.deleted');

        return response()->noContent();
    }

    /** Кнопки раздела: опубликовать/отклонить/приостановить/закрыть вакансию, подтвердить/заблокировать компанию */
    public function action(Request $request, string $resource, string $id, string $action): JsonResponse
    {
        $definition = $this->definition($resource);
        abort_unless(array_key_exists($action, $definition->actions) && $action !== 'document', 404);
        $record = $definition->model::findOrFail($id);

        $this->manager->action($request, $definition, $record, $action);
        $this->audit->log($request->user(), $record, "admin.{$action}");

        return response()->json(['data' => $this->present($definition, $record->refresh())]);
    }

    // ---------- Вспомогательное ----------

    private function definition(string $resource): AdminResource
    {
        abort_if(in_array($resource, self::DEDICATED, true), 404);

        return AdminRegistry::find($resource);
    }

    private function present(AdminResource $definition, Model $record): array
    {
        $values = [];
        $files = [];
        foreach ($definition->fields as $field) {
            $name = $field['name'];
            $value = $record->{$name};
            $values[$name] = match ($field['type']) {
                'boolean' => (bool) $value,
                'translations' => collect(config('jobflow.locales'))->mapWithKeys(fn (string $locale) => [$locale => is_array($value) ? (string) ($value[$locale] ?? '') : ''])->all(),
                'list' => is_array($value) ? implode(', ', $value) : (string) ($value ?? ''),
                'datetime' => $value ? Carbon::parse($value)->timezone(self::TIMEZONE)->format('Y-m-d\TH:i') : '',
                'file' => $value ? (string) $value : '',
                default => AdminView::raw($value),
            };
            if ($field['type'] === 'file') {
                $files[$name] = $this->fileUrl($record);
            }
        }

        return [
            'id' => (string) $record->getKey(),
            'label' => $definition->label($record),
            'values' => $values,
            'files' => (object) $files,
            // Статус записи — чтобы показать доступные действия
            'status' => ($status = $record->getAttribute('status')) instanceof BackedEnum ? $status->value : (is_scalar($status) ? $status : null),
        ];
    }

    /**
     * Ячейка таблицы в виде данных, а не HTML: фронтенд сам рисует бейджи, даты и логотипы.
     *
     * @return array{type: string, text?: string, value?: mixed, tone?: string, url?: string|null, href?: string}
     */
    private function cell(Model $record, string $column): array
    {
        if ($column === 'logo_preview') {
            return [
                'type' => 'image',
                'url' => $record->logo_file_id ? $this->fileUrl($record) : null,
                // Знак банка из public/banks на фронте — по ключу банка
                'bank_key' => $record instanceof Bank ? $record->slug : ($record instanceof Company ? Bank::slugById($record->bank_id) : null),
                'text' => mb_strtoupper(mb_substr((string) ($record->name ?? $record->slug ?? '?'), 0, 2)),
            ];
        }

        if (str_ends_with($column, '_ru')) {
            $name = $record->{substr($column, 0, -3)};

            return ['type' => 'text', 'text' => (string) (is_array($name) ? ($name['ru'] ?? reset($name) ?: '') : $name)];
        }

        $value = $record->{$column};

        // «Команда 3 / 5» у компании ведёт к её команде
        if ($column === 'team_size' && $record instanceof Company) {
            return ['type' => 'text', 'text' => (string) $value, 'href' => "/admin/teams?company={$record->id}"];
        }

        if ($value instanceof Model) {
            $value = $value->name ?? $value->full_name ?? $value->title ?? $value->slug ?? $value->code;
            if (is_array($value)) {
                $value = $value['ru'] ?? reset($value);
            }
        }
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }
        if ($value instanceof Carbon) {
            return ['type' => 'date', 'value' => $value->toIso8601String()];
        }
        if (is_bool($value)) {
            return ['type' => 'bool', 'value' => $value];
        }
        if ($value === null || $value === '' || $value === []) {
            return ['type' => 'empty'];
        }
        if (in_array($column, ['status', 'visibility', 'plan', 'billing_period'], true) && is_scalar($value)) {
            $tone = in_array($value, ['published', 'active', 'paid', 'hired', 'approved', 'accepted', 'connected'], true) ? 'green'
                : (in_array($value, ['moderation', 'pending_payment', 'new', 'pending_review', 'pending', 'in_progress'], true) ? 'accent' : 'muted');
            $label = defined($record::class.'::STATUS_LABELS') ? ($record::STATUS_LABELS[$value] ?? $value) : $value;

            return ['type' => 'status', 'value' => (string) $value, 'text' => (string) $label, 'tone' => $tone];
        }
        if (is_array($value)) {
            $value = array_is_list($value) ? implode(', ', array_map(fn ($item) => is_scalar($item) ? $item : json_encode($item), $value)) : ($value['ru'] ?? json_encode($value, JSON_UNESCAPED_UNICODE));
        }

        return ['type' => 'text', 'text' => (string) $value];
    }

    /** @return list<array{value: string, label: string}> */
    private function options(array $options): array
    {
        return collect($options)->map(fn ($label, $value) => ['value' => (string) $value, 'label' => (string) $label])->values()->all();
    }

    /** Варианты фильтра: флажки — «да/нет», остальное — значения из данных (как в :8080) */
    private function filterOptions(AdminResource $definition, Model $model, string $column): array
    {
        if (($model->getCasts()[$column] ?? null) === 'boolean') {
            return [['value' => '1', 'label' => 'да'], ['value' => '0', 'label' => 'нет']];
        }

        $options = AdminView::filterOptions($definition, $column);
        if ($column === 'status' && defined($definition->model.'::STATUS_LABELS')) {
            $options = collect($options)->mapWithKeys(fn ($label, $value) => [$value => $definition->model::STATUS_LABELS[$value] ?? $label])->all();
        }

        return $this->options($options);
    }

    private function fileUrl(Model $record): ?string
    {
        return match (true) {
            $record instanceof Bank && $record->logo_file_id => route('banks.logo', $record->slug),
            $record instanceof Company && $record->logo_file_id => route('files.logo', $record->slug),
            default => null,
        };
    }
}
