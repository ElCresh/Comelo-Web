<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Place;
use Carbon\CarbonImmutable;

/**
 * place.create: id_conflict if the place id is already used (by a place of this household,
 * deleted or not, or by any entity of another household); otherwise the place is created.
 */
class PlaceCreate implements OperationHandler
{
    public function __construct(
        private readonly IdRegistry $ids,
        private readonly Sequence $sequence,
    ) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $exists = Place::withTrashed()->whereBelongsTo($household)->whereKey($data['place_id'])->exists();

        if ($exists || $this->ids->usedElsewhere($household, $data['place_id'])) {
            return Outcome::rejected('id_conflict');
        }

        Place::create([
            'id' => $data['place_id'],
            'household_id' => $household->getKey(),
            'name' => $data['name'],
            'type' => $data['type'],
            'position' => $data['position'],
            'seq' => $this->sequence->next($household),
        ]);

        return Outcome::applied();
    }
}
