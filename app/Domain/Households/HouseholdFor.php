<?php

namespace App\Domain\Households;

use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/**
 * Finds a household of a member, with their membership in "pivot" and "members_count".
 *
 * Non-members, deleted households and malformed ids are all the same: not found.
 */
class HouseholdFor
{
    /**
     * @throws ModelNotFoundException
     */
    public function __invoke(User $user, string $id): Household
    {
        if (! Str::isUuid($id)) {
            throw (new ModelNotFoundException)->setModel(Household::class, [$id]);
        }

        return $user->households()->withCount('members')->whereKey(strtolower($id))->firstOrFail();
    }
}
