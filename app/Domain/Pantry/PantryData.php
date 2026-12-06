<?php

namespace App\Domain\Pantry;

use App\Models\Household;
use App\Models\Place;

/**
 * What the pantry page shows of a household at one cursor.
 */
final readonly class PantryData
{
    /**
     * @param  int  $cursor  the household's last_seq when the data was read
     * @param  list<PantryRow>  $showcase  lines to use soon: expired first, then by effective expiry, then name
     * @param  list<array{place: Place, rows: list<PantryRow>}>  $places  every place by position; rows by
     *                                                                    effective expiry (undated last), then name
     */
    public function __construct(
        public Household $household,
        public int $cursor,
        public array $showcase,
        public array $places,
    ) {}

    /**
     * Every line of the pad, place after place.
     *
     * @return list<PantryRow>
     */
    public function rows(): array
    {
        return array_merge([], ...array_map(fn (array $group) => $group['rows'], $this->places));
    }

    /**
     * The line with the given key (the id of its oldest item), if it is still there.
     */
    public function row(string $key): ?PantryRow
    {
        foreach ($this->rows() as $row) {
            if ($row->key === $key) {
                return $row;
            }
        }

        return null;
    }
}
