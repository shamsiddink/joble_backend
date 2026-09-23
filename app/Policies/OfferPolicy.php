<?php

namespace App\Policies;

use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\User;

class OfferPolicy
{
    public function manage(User $user, Offer $offer): bool
    {
        return $user->is_admin || $user->isMemberOf($offer->company_id);
    }

    /** Удалять можно только черновики. */
    public function delete(User $user, Offer $offer): bool
    {
        return $this->manage($user, $offer) && $offer->status === OfferStatus::Draft;
    }
}
