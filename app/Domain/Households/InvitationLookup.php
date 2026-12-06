<?php

namespace App\Domain\Households;

use App\Models\HouseholdInvitation;

/**
 * Finds invitations by the hash of their token and tells whether they can still be used.
 */
class InvitationLookup
{
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The invitation with this token, usable or not; null if no such invitation exists.
     */
    public function find(string $token): ?HouseholdInvitation
    {
        return HouseholdInvitation::with(['household' => fn ($query) => $query->withTrashed()])->where('token_hash', self::hash($token))->first();
    }

    /**
     * Not accepted, not revoked, not expired, and its household is not deleted.
     */
    public function isValid(HouseholdInvitation $invitation): bool
    {
        return $invitation->accepted_at === null
            && $invitation->revoked_at === null
            && $invitation->expires_at->isFuture()
            && $invitation->household !== null
            && ! $invitation->household->trashed();
    }

    public function findValid(string $token): ?HouseholdInvitation
    {
        $invitation = $this->find($token);

        return $invitation !== null && $this->isValid($invitation) ? $invitation : null;
    }
}
