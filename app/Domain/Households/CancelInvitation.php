<?php

namespace App\Domain\Households;

use App\Models\Household;
use Illuminate\Support\Str;

/** Revokes an invitation that is neither accepted nor revoked; anything else is a 404. */
class CancelInvitation
{
    public function __invoke(Household $household, string $invitationId): void
    {
        $revoked = Str::isUuid($invitationId)
            ? $household->invitations()
                ->whereKey(strtolower($invitationId))
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()])
            : 0;

        // Zero rows: unknown, already used or revoked (also when a concurrent acceptance won).
        abort_if($revoked === 0, 404);
    }
}
