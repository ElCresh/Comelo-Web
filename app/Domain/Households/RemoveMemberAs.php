<?php

namespace App\Domain\Households;

use App\Exceptions\CodedHttpException;
use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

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

        // The checks above read the state loaded with the request. Repeat them under the
        // household lock, so two people leaving at once cannot both pass the last-member rule
        // and a role changed meanwhile is the one that counts.
        $check = function () use ($household, $actor, $userId, $leaving): void {
            $members = DB::table('household_members')->where('household_id', $household->getKey());
            $role = (clone $members)->where('user_id', $actor->getKey())->value('role');

            if ($role === null || (! $leaving && $role !== 'owner')) {
                throw new CodedHttpException(403, 'forbidden');
            }

            if (! (clone $members)->where('user_id', $userId)->exists()) {
                throw (new ModelNotFoundException)->setModel(User::class, [$userId]);
            }

            if ($leaving && ! (clone $members)->where('user_id', '!=', $userId)->exists()) {
                throw new CodedHttpException(409, 'last_member');
            }
        };

        ($this->removeMember)($household, $member, $check);
    }
}
