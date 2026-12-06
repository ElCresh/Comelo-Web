<?php

namespace App\Domain\Sync;

use App\Models\Household;
use Illuminate\Support\Facades\DB;

/**
 * The change counter of a household: every stored change takes the next value as its seq.
 */
class Sequence
{
    /**
     * Increments the household's last_seq and returns the new value.
     *
     * The caller must run inside a transaction holding the household row lock, so that
     * concurrent changes never receive the same value.
     */
    public function next(Household $household): int
    {
        DB::table('households')->where('id', $household->getKey())->increment('last_seq');

        $seq = (int) DB::table('households')->where('id', $household->getKey())->value('last_seq');

        $household->forceFill(['last_seq' => $seq])->syncOriginalAttribute('last_seq');

        return $seq;
    }
}
