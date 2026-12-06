<?php

namespace App\Domain\Households;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;

/**
 * Creates a single-use invitation valid for 7 days.
 *
 * The token carries 128 random bits (base64url, 22 characters); only its SHA-256 hash is stored.
 */
class CreateInvitation
{
    public const VALID_DAYS = 7;

    /**
     * @return array{invitation: HouseholdInvitation, token: string} The plain token is available only here.
     */
    public function __invoke(Household $household, User $by): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        $invitation = $household->invitations()->create([
            'token_hash' => InvitationLookup::hash($token),
            'created_by' => $by->getKey(),
            'expires_at' => now()->addDays(self::VALID_DAYS),
        ]);

        return ['invitation' => $invitation, 'token' => $token];
    }
}
