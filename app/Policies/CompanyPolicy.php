<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $user->is_admin || $user->isMemberOf($company);
    }

    /** Реквизиты, логотип, участники — только owner/admin компании. */
    public function update(User $user, Company $company): bool
    {
        return $user->is_admin || $user->canManage($company);
    }

    /** Публиковать вакансии может любой участник активной или ожидающей проверки компании. */
    public function createOffer(User $user, Company $company): bool
    {
        return $user->isMemberOf($company) && $company->status->value !== 'blocked';
    }
}
