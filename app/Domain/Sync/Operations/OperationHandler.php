<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\Outcome;
use App\Models\Household;
use Carbon\CarbonImmutable;

/**
 * The rule of one operation type. Runs under the household lock, with data already valid
 * against the schema of the type and product aliases resolved.
 */
interface OperationHandler
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome;
}
