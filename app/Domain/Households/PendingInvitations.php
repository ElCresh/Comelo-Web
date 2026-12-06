<?php

namespace App\Domain\Households;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use Illuminate\Database\Eloquent\Collection;

/** Invitations still usable: not accepted, not revoked, not expired; oldest first. */
class PendingInvitations
{
    /**
     * @return Collection<int, HouseholdInvitation>
     */
    public function __invoke(Household $household): Collection
    {
        return $household->invitations()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }
}
