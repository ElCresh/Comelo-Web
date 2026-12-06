<?php

namespace App\Domain\Households;

use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The households of a person, with their membership in "pivot" and the counts
 * "members_count" and "places_count", ordered by name then id.
 */
class HouseholdList
{
    /**
     * @return Collection<int, Household>
     */
    public function __invoke(User $user): Collection
    {
        return $user->households()
            ->withCount(['members', 'places'])
            ->orderBy('households.name')
            ->orderBy('households.id')
            ->get();
    }
}
