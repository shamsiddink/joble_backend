<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    /** Рекрутер компании, разместившей вакансию. */
    public function review(User $user, Application $application): bool
    {
        // Вакансия читается без скоупа рабочего пространства: отклик мог прийти
        // в вакансию другого пространства, а право даёт членство в компании
        $companyId = $application->offer()->withoutGlobalScope('tenant')->value('company_id');

        // Отклик — персональные данные кандидата: только подтверждённому банку
        return $user->is_admin || ($companyId !== null && $user->worksAt($companyId));
    }

    /** Отозвать может только сам кандидат. */
    public function withdraw(User $user, Application $application): bool
    {
        return $application->user_id === $user->id;
    }
}
