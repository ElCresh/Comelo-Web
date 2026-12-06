<?php

namespace App\Domain\Households;

use App\Models\Household;

/**
 * Soft-deletes a household: every later call on it is 404 and its invitations stop working.
 * The purge command removes the data after the retention period.
 */
class DeleteHousehold
{
    public function __invoke(Household $household): void
    {
        $household->delete();
    }
}
