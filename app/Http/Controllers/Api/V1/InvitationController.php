<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Bank;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Services\TeamInvitations;
use App\Support\BankVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Страница приглашения в команду банка (ссылка из письма, /invite/{token} на сайте).
 * Работает и для гостя: по ссылке человек создаёт аккаунт сразу с почтой приглашения.
 */
class InvitationController extends Controller
{
    public function __construct(private readonly TeamInvitations $invitations) {}

    /** GET /invitations/{token} — что это за приглашение и что делать дальше */
    public function show(string $token): JsonResponse
    {
        $invitation = $this->find($token);
        $company = $invitation->company;

        return response()->json(['data' => [
            'status' => $invitation->status,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'expires_at' => $invitation->expires_at,
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'bank_key' => Bank::slugById($company->bank_id),
                'logo_url' => $company->logo_file_id ? route('files.logo', $company->slug) : null,
            ],
            // true — аккаунт с этой почтой уже есть: нужно войти (по коду); false — создать (только имя)
            'account_exists' => User::where('email', $invitation->email)->exists(),
        ]]);
    }

    /**
     * POST /invitations/{token}/accept
     *   с токеном входа — принимает приглашение в текущий аккаунт (почта должна совпадать);
     *   без токена — создаёт аккаунт {full_name} и сразу входит. Пароля нет: сотрудник банка входит
     *   по коду на корпоративную почту, а то, что почта его, доказывает ссылка из письма.
     */
    public function accept(Request $request, string $token): JsonResponse
    {
        $invitation = $this->find($token);
        $this->invitations->assertUsable($invitation);

        $user = $request->user('sanctum');
        $created = false;

        if (! $user) {
            if (User::where('email', $invitation->email)->exists()) {
                return response()->json([
                    'message' => BankVerification::text(
                        'Bu pochta bilan akkaunt bor. Avval tizimga kiring, keyin taklifnomani qabul qiling.',
                        'Аккаунт с этой почтой уже есть. Войдите в него и примите приглашение.',
                        'An account with this e-mail already exists. Sign in and accept the invitation.',
                    ),
                    'code' => 'login_required',
                ], 409);
            }

            $data = $request->validate([
                'full_name' => ['required', 'string', 'min:2', 'max:150'],
                'locale' => ['nullable', 'in:uz,ru,en'],
                'device_name' => ['nullable', 'string', 'max:100'],
            ], [
                'full_name.*' => BankVerification::text('Ism va familiyangizni kiriting.', 'Укажите имя и фамилию.', 'Enter your full name.'),
            ]);
            $created = true;
        }
        abort_if($user?->is_blocked, 403, BankVerification::text('Akkaunt bloklangan. Qoʻllab-quvvatlash xizmatiga yozing.', 'Аккаунт заблокирован. Напишите в поддержку.', 'Account is blocked. Contact support.'));

        $user = DB::transaction(function () use ($invitation, $user, $request) {
            $user ??= User::create([
                'full_name' => $request->input('full_name'),
                'email' => $invitation->email,
                'locale' => $request->input('locale', app()->getLocale()),
            ])->refresh();

            $this->invitations->accept($invitation, $user);

            return $user;
        });

        return response()->json([
            // Новому аккаунту сразу выдаём токен, как при регистрации
            'token' => $created ? $user->createToken($request->input('device_name', 'api'))->plainTextToken : null,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->load('companies', 'candidateProfile')),
            'company_id' => $invitation->company_id,
        ], $created ? 201 : 200);
    }

    private function find(string $token): CompanyInvitation
    {
        $invitation = strlen($token) <= 100 ? CompanyInvitation::findByToken($token) : null;
        abort_unless($invitation, 404, BankVerification::text(
            'Taklifnoma topilmadi. Havolani tekshiring.',
            'Приглашение не найдено. Проверьте ссылку.',
            'Invitation not found. Check the link.',
        ));

        return $invitation->load('company');
    }
}
