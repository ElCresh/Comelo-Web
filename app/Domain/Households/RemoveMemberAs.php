<?php

namespace App\Domain\Households;

use App\Exceptions\CodedHttpException;
use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Removes a member on behalf of the actor: a person leaves on their own, or the owner
 * removes someone else. The last member cannot leave (they delete the household instead).
 */
class RemoveMemberAs
{
    public function __construct(private readonly RemoveMember $removeMember) {}

    /**
     * @param  Household  $household  loaded with the actor's own membership in "pivot"
     *
     * @throws CodedHttpException
     * @throws ModelNotFoundException
     */
    public function __invoke(Household $household, User $actor, int $userId): void
    {
        $pivot = $household->pivot;

        // Fail closed: the membership must be the actor's own, whoever loaded the household.
        if ($pivot === null || (int) $pivot->user_id !== (int) $actor->getKey()) {
            throw new CodedHttpException(403, 'forbidden');
        }

        $leaving = $userId === $actor->getKey();

        if (! $leaving && $pivot->role !== 'owner') {
            throw new CodedHttpException(403, 'forbidden');
        }

        $member = $household->members()->whereKey($userId)->firstOrFail();

        if ($leaving && ! $household->members()->whereKeyNot($userId)->exists()) {
            throw new CodedHttpException(409, 'last_member');
        }

        ($this->removeMember)($household, $member);
    }
}
