<?php

namespace App\Domain\Households;

use App\Models\Household;
use App\Models\User;

/** Mutes or unmutes the notifications of one household for one member. */
class SetNotificationsMuted
{
    public function __invoke(User $user, Household $household, bool $muted): void
    {
        $user->households()->updateExistingPivot($household->getKey(), ['notifications_muted' => $muted]);
    }
}
