<?php

namespace App\Policies;

use App\Models\Cv;
use App\Models\User;

/**
 * CV — личные данные кандидата: читать и менять может только владелец.
 * Работодатель видит не CV, а PDF, приложенный к отклику (через существующий /employer/applications/{id}/cv).
 */
class CvPolicy
{
    public function view(User $user, Cv $cv): bool
    {
        return $cv->user_id === $user->id;
    }

    public function update(User $user, Cv $cv): bool
    {
        return $cv->user_id === $user->id;
    }

    public function delete(User $user, Cv $cv): bool
    {
        return $cv->user_id === $user->id;
    }
}
