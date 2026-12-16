<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Enums\CompanyRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Services\TeamInvitations;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Приглашения в команду банка (кабинет работодателя). Доступно владельцу и администратору банка.
 * Правила — в App\Services\TeamInvitations.
 */
class CompanyInvitationController extends Controller
{
    public function __construct(private readonly TeamInvitations $invitations) {}

    /** GET /employer/companies/{company}/invitations — ожидающие приглашения, места и домены банка */
    public function index(Company $company): JsonResponse
    {
        Gate::authorize('update', $company);

        return response()->json($this->payload($company));
    }

    /** POST /employer/companies/{company}/invitations {email, role: admin|recruiter} */
    public function store(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('update', $company);

        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'role' => ['required', 'in:admin,recruiter'],
        ], [
            'email.*' => BankVerification::text(
                'Xodimning ishchi pochtasini kiriting.',
                'Укажите рабочую почту сотрудника.',
                'Enter the member\'s work e-mail.',
            ),
            'role.*' => BankVerification::text(
                'Rol: bank administratori yoki rekruter. Egasini faqat platforma administratori tayinlaydi.',
                'Роль — администратор банка или рекрутер. Владельца назначает только администратор площадки.',
                'Role must be bank administrator or recruiter. The owner is appointed by the platform administrator.',
            ),
        ]);

        $this->invitations->invite($company, $data['email'], CompanyRole::from($data['role']), $request->user());

        return response()->json($this->payload($company), 201);
    }

    /** DELETE /employer/companies/{company}/invitations/{invitation} — отозвать */
    public function destroy(Request $request, Company $company, CompanyInvitation $invitation): Response
    {
        Gate::authorize('update', $company);
        abort_unless($invitation->company_id === $company->id, 404);

        $this->invitations->revoke($invitation, $request->user());

        return response()->noContent();
    }

    private function payload(Company $company): array
    {
        $pending = CompanyInvitation::where('company_id', $company->id)->pending()->with('inviter')->latest()->get();

        return [
            'data' => $pending->map(fn (CompanyInvitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'status' => $invitation->status,
                'invited_by' => $invitation->inviter?->full_name,
                'created_at' => $invitation->created_at,
                'expires_at' => $invitation->expires_at,
            ])->all(),
            'meta' => [
                'seats' => $this->invitations->seats($company),
                // На какие домены можно приглашать; пусто — домен банка ещё не задан администратором площадки
                'domains' => $this->invitations->officialDomains($company),
            ],
        ];
    }
}
