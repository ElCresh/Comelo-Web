<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Place;
use Carbon\CarbonImmutable;

/**
 * place.update: unknown_place, place_deleted; otherwise writes the fields present
 * (the last one received wins, field by field).
 */
class PlaceUpdate implements OperationHandler
{
    private const FIELDS = ['name', 'type', 'position'];

    public function __construct(private readonly Sequence $sequence) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $place = Place::withTrashed()->whereBelongsTo($household)->find($data['place_id']);

        if ($place === null) {
            return Outcome::rejected('unknown_place');
        }

        if ($place->trashed()) {
            return Outcome::rejected('place_deleted');
        }

        $fields = array_intersect_key($data, array_flip(self::FIELDS));

        if ($fields !== []) {
            $place->forceFill($fields + ['seq' => $this->sequence->next($household)])->save();
        }

        return Outcome::applied();
    }
}
