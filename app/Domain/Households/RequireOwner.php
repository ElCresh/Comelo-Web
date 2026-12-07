<?php

namespace App\Domain\Households;

use App\Exceptions\CodedHttpException;
use App\Models\Household;
use App\Models\User;

/**
 * Refuses anyone but the owner. Expects the household loaded with the actor's own membership in
 * "pivot"; a missing membership, or one that belongs to someone else, is refused as well.
 */
class RequireOwner
{
    /**
     * @throws CodedHttpException
     */
    public function __invoke(Household $household, User $actor): void
    {
        $pivot = $household->pivot;

        if ($pivot === null || (int) $pivot->user_id !== (int) $actor->getKey() || $pivot->role !== 'owner') {
            throw new CodedHttpException(403, 'forbidden');
        }
    }
}
