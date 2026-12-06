<?php

namespace App\Domain\Households;

use App\Exceptions\CodedHttpException;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Adds a person to the household of a valid invitation and consumes it.
 */
class AcceptInvitation
{
    public function __construct(private readonly InvitationLookup $lookup) {}

    /**
     * @throws ModelNotFoundException The token is unknown or no longer valid.
     * @throws CodedHttpException 409 already_member.
     */
    public function __invoke(User $user, string $token): Household
    {
        return DB::transaction(function () use ($user, $token): Household {
            $found = $this->lookup->find($token);

            if ($found === null) {
                throw (new ModelNotFoundException)->setModel(HouseholdInvitation::class);
            }

            // Serializes with other changes of the same household and with a second use of the token.
            Household::withTrashed()->whereKey($found->household_id)->lockForUpdate()->first();
            $invitation = HouseholdInvitation::with(['household' => fn ($query) => $query->withTrashed()])->whereKey($found->getKey())->lockForUpdate()->first();

            if ($invitation === null || ! $this->lookup->isValid($invitation)) {
                throw (new ModelNotFoundException)->setModel(HouseholdInvitation::class);
            }

            $household = $invitation->household;

            if ($household->members()->whereKey($user->getKey())->exists()) {
                throw new CodedHttpException(409, 'already_member');
            }

            $household->members()->attach($user->getKey(), ['role' => 'member', 'joined_at' => now()]);
            $invitation->update(['accepted_by' => $user->getKey(), 'accepted_at' => now()]);

            return $household;
        });
    }
}
