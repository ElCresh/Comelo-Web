<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use Carbon\CarbonImmutable;

/**
 * place.delete: unknown_place; applied with no effect if already deleted; place_not_empty
 * while the place has items that are not closed; otherwise a soft delete.
 */
class PlaceDelete implements OperationHandler
{
    public function __construct(private readonly Sequence $sequence) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $place = Place::withTrashed()->whereBelongsTo($household)->find($data['place_id']);

        if ($place === null) {
            return Outcome::rejected('unknown_place');
        }

        if ($place->trashed()) {
            return Outcome::applied();
        }

        $notEmpty = Item::whereBelongsTo($household)->where('place_id', $place->getKey())->whereNull('closed_at')->exists();

        if ($notEmpty) {
            return Outcome::rejected('place_not_empty');
        }

        $place->forceFill([
            'deleted_at' => $now,
            'seq' => $this->sequence->next($household),
        ])->save();

        return Outcome::applied();
    }
}
