<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminRegistry;
use App\Admin\ResourceManager;
use App\Enums\CompanyRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Services\AuditLogger;
use App\Services\TeamInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        private readonly ResourceManager $manager,
    ) {}

    public function index(Request $request, string $resource): View
    {
        $definition = AdminRegistry::find($resource);
        $query = $this->manager->listQuery($definition, $request);

        return view('admin.index', [
            'definition' => $definition,
            'records' => $query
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

        // Админка на русском: сообщения проверок формы — тоже по-русски
        app()->setLocale('ru');
        $record = new $definition->model;
        $this->manager->fill($request, $definition, $record, labelled: true);
        $this->audit->log($request->user(), $record, 'admin.created');

        return redirect()
            ->route('admin.resource.edit', [$resource, (string) $record->getKey()])
            ->with('status', 'Запись создана');
    }

    public function update(Request $request, string $resource, string $id): RedirectResponse
    {
        $definition = AdminRegistry::find($resource);
        abort_unless($definition->canEdit, 403);

        app()->setLocale('ru');
        $record = $definition->model::findOrFail($id);
        $this->manager->fill($request, $definition, $record, labelled: true);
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
            $this->manager->action($request, $definition, $record, $action);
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
}
