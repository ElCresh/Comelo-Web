<?php

namespace App\Domain\Households;

use App\Exceptions\CodedHttpException;
use App\Models\Household;

/** Refuses anyone but the owner; expects the household loaded with the membership in "pivot". */
class RequireOwner
{
    /**
     * @throws CodedHttpException
     */
    public function __invoke(Household $household): void
    {
        if ($household->pivot?->role !== 'owner') {
            throw new CodedHttpException(403, 'forbidden');
        }
    }
}
