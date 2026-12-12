<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminRegistry;
use App\Admin\AdminResource;
use App\Enums\OfferStatus;
use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Services\AuditLogger;
use App\Services\FileStorage;
use App\Services\OfferIndexer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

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

        if ($term = trim((string) $request->query('q'))) {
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
        $record->delete();

        return redirect()->route('admin.resource.index', $resource)->with('status', 'Удалено');
    }

    /** Кнопки в списке: модерация вакансий, проверка и блокировка компаний. */
    public function action(Request $request, string $resource, string $id, string $action): RedirectResponse
    {
        $definition = AdminRegistry::find($resource);
        abort_unless(array_key_exists($action, $definition->actions), 404);

        $record = $definition->model::findOrFail($id);

        match ($resource) {
            'offers' => $this->offerAction($record, $action),
            'companies' => $record->forceFill(match ($action) {
                'verify' => ['status' => 'active', 'verified_at' => now()],
                'block' => ['status' => 'blocked'],
            })->save(),
            default => abort(404),
        };

        $this->audit->log($request->user(), $record, "admin.{$action}");

        return back()->with('status', $definition->actions[$action].' — готово');
    }

    private function offerAction(Offer $offer, string $action): void
    {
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
