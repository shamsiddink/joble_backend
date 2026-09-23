<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    /** Рекрутер компании, разместившей вакансию. */
    public function review(User $user, Application $application): bool
    {
        return $user->is_admin || $user->isMemberOf($application->offer->company_id);
    }

    /** Отозвать может только сам кандидат. */
    public function withdraw(User $user, Application $application): bool
    {
        return $application->user_id === $user->id;
    }
}
