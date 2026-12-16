<?php

namespace App\Services;

use App\Enums\CompanyRole;
use App\Enums\CompanyStatus;
use App\Models\Bank;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Models\VerifiedEmailDomain;
use App\Notifications\CompanyInvitationMail;
use App\Support\BankVerification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Команда банка собирается только приглашениями.
 *
 *  Администратор площадки приглашает владельца (любая роль, любая почта) — этим он подтверждает банк.
 *  Владелец и администратор банка приглашают сотрудников (admin, recruiter) только на почту
 *  в официальном домене банка («Домены банков» в /admin) и только пока есть свободные места.
 *  Приглашённый сам принимает приглашение по ссылке из письма: это подтверждает, что ящик его.
 */
class TeamInvitations
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Создаёт приглашение и отправляет письмо.
     *
     * @return array{0: CompanyInvitation, 1: string} приглашение и ссылка из письма
     *                                                (ссылку показываем только администратору площадки)
     */
    public function invite(Company $company, string $email, CompanyRole $role, User $by): array
    {
        $email = mb_strtolower(trim($email));
        $byPlatformAdmin = (bool) $by->is_admin;

        if ($company->status === CompanyStatus::Blocked) {
            $this->fail('email', 'Bank bloklangan.', 'Банк заблокирован.', 'The bank is blocked.');
        }

        if (! $byPlatformAdmin) {
            if ($company->verified_at === null) {
                $this->fail('email',
                    'Avval bank tasdiqlanishi kerak.',
                    'Приглашать сотрудников можно после подтверждения банка.',
                    'The bank must be verified before inviting members.');
            }
            if ($role === CompanyRole::Owner) {
                $this->fail('role',
                    'Egasini faqat platforma administratori tayinlaydi.',
                    'Владельца банка назначает только администратор площадки.',
                    'Only the platform administrator can appoint the bank owner.');
            }
            $this->assertOfficialDomain($company, $email);
        }

        if ($company->members()->where('users.email', $email)->exists()) {
            $this->fail('email', 'Bu xodim allaqachon jamoada.', 'Этот сотрудник уже в команде.', 'This person is already on the team.');
        }

        [$invitation, $token] = DB::transaction(function () use ($company, $email, $role, $by, $byPlatformAdmin) {
            // Блокируем компанию: два одновременных приглашения не должны обойти лимит мест
            Company::whereKey($company->id)->lockForUpdate()->first();

            // Повторное приглашение на ту же почту заменяет прежнее
            CompanyInvitation::where('company_id', $company->id)->where('email', $email)->pending()
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $seats = $this->seats($company);
            if ($seats['used'] >= $seats['limit']) {
                $this->fail('email',
                    "Jamoada joy qolmadi ({$seats['limit']} ta). Limitni oshirish uchun platforma administratoriga murojaat qiling.",
                    "В команде не осталось мест (лимит — {$seats['limit']}). Увеличить лимит может администратор площадки.",
                    "No seats left on the team (limit: {$seats['limit']}). Ask the platform administrator to raise it.");
            }

            $token = Str::random(48);
            $invitation = new CompanyInvitation(['company_id' => $company->id, 'email' => $email, 'role' => $role]);
            $invitation->forceFill([
                'token_hash' => hash('sha256', $token),
                'invited_by' => $by->id,
                'expires_at' => now()->addDays(config('jobflow.team.invitation_ttl_days')),
            ])->save();

            // Приглашая человека, администратор площадки ручается за банк
            if ($byPlatformAdmin && $company->verified_at === null) {
                BankVerification::markVerified($company, $by, 'Подтверждён приглашением от администратора площадки');
            }

            $this->audit->log($by, $company, 'member_invited', ['email' => $email, 'role' => $role->value]);

            return [$invitation, $token];
        });

        // Адрес сайта — JOBFLOW_SITE_URL, тот же, что в письме о смене пароля
        $url = rtrim(config('jobflow.site_url'), '/').'/invite/'.$token;
        Notification::route('mail', $email)->notify(new CompanyInvitationMail(
            $url,
            $company->name,
            ['owner' => 'bank egasi', 'admin' => 'bank administratori', 'recruiter' => 'rekruter'][$role->value],
            ['owner' => 'владелец', 'admin' => 'администратор банка', 'recruiter' => 'рекрутер'][$role->value],
        ));

        return [$invitation, $url];
    }

    public function revoke(CompanyInvitation $invitation, User $by): void
    {
        if ($invitation->status !== 'pending') {
            return;
        }

        $invitation->forceFill(['revoked_at' => now()])->save();
        $this->audit->log($by, $invitation->company, 'invitation_revoked', ['email' => $invitation->email]);
    }

    /**
     * Пользователь принимает приглашение. Почта аккаунта должна совпадать с почтой приглашения:
     * ссылку нельзя передать другому человеку.
     */
    public function accept(CompanyInvitation $invitation, User $user): Company
    {
        return DB::transaction(function () use ($invitation, $user) {
            $invitation = CompanyInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $this->assertUsable($invitation);

            if (mb_strtolower($user->email) !== $invitation->email) {
                $this->fail('email',
                    "Taklifnoma {$invitation->email} manziliga yuborilgan. Shu pochta bilan kiring.",
                    "Приглашение отправлено на {$invitation->email}. Войдите в аккаунт с этой почтой.",
                    "The invitation was sent to {$invitation->email}. Sign in with that e-mail.");
            }

            $company = $invitation->company;
            $current = $user->roleIn($company);
            // Владельца приглашением ниже не опускаем
            if ($current !== CompanyRole::Owner) {
                $company->members()->syncWithoutDetaching([$user->id => ['role' => $invitation->role->value]]);
            }

            $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
            // Человек открыл ссылку из письма — значит, ящик его
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $this->audit->log($user, $company, 'invitation_accepted', ['role' => $invitation->role->value]);

            return $company;
        });
    }

    /** Приглашение ещё действует, иначе — понятная ошибка */
    public function assertUsable(CompanyInvitation $invitation): void
    {
        match ($invitation->status) {
            'accepted' => $this->fail('token', 'Taklifnoma allaqachon qabul qilingan.', 'Приглашение уже принято.', 'The invitation has already been accepted.'),
            'revoked' => $this->fail('token', 'Taklifnoma bekor qilingan.', 'Приглашение отозвано.', 'The invitation has been revoked.'),
            'expired' => $this->fail('token',
                'Taklifnoma muddati tugagan. Yangisini soʻrang.',
                'Срок приглашения истёк. Попросите прислать новое.',
                'The invitation has expired. Ask for a new one.'),
            default => null,
        };

        if ($invitation->company->status === CompanyStatus::Blocked) {
            $this->fail('token', 'Bank bloklangan.', 'Банк заблокирован.', 'The bank is blocked.');
        }
    }

    /** Места в команде: участники и ожидающие приглашения */
    public function seats(Company $company): array
    {
        $members = $company->members()->count();
        $pending = CompanyInvitation::where('company_id', $company->id)->pending()->count();

        return [
            // Лимит задаёт администратор площадки у компании (/admin → Компании), по умолчанию 5
            'limit' => (int) $company->seats_limit,
            'used' => $members + $pending,
            'members' => $members,
            'pending' => $pending,
        ];
    }

    /** Официальные почтовые домены банка компании */
    public function officialDomains(Company $company): array
    {
        $slug = Bank::slugById($company->bank_id);

        return $slug === null ? [] : VerifiedEmailDomain::where('bank_slug', $slug)->orderBy('domain')->pluck('domain')->all();
    }

    private function assertOfficialDomain(Company $company, string $email): void
    {
        $domains = $this->officialDomains($company);

        if (! $domains) {
            $this->fail('email',
                'Bankingizning rasmiy pochta domeni hali kiritilmagan. Platforma administratoriga murojaat qiling.',
                'Официальный почтовый домен вашего банка ещё не указан. Обратитесь к администратору площадки.',
                'Your bank\'s official e-mail domain is not set yet. Contact the platform administrator.');
        }

        if (! in_array(VerifiedEmailDomain::normalize($email), $domains, true)) {
            $list = '@'.implode(', @', $domains);
            $this->fail('email',
                "Xodimni faqat bankning ishchi pochtasiga taklif qilish mumkin: {$list}.",
                "Пригласить сотрудника можно только на рабочую почту банка: {$list}.",
                "Members can be invited only to the bank's work e-mail: {$list}.");
        }
    }

    private function fail(string $field, string $uz, string $ru, string $en): never
    {
        throw ValidationException::withMessages([$field => [BankVerification::text($uz, $ru, $en)]]);
    }
}
