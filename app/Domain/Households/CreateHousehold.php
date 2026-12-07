<?php

namespace App\Domain\Households;

use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a household owned by a person, with the default places fridge, freezer and pantry.
 */
class CreateHousehold
{
    /**
     * Default places, in display order.
     */
    public const PLACES = ['fridge', 'freezer', 'pantry'];

    public function __construct(private readonly Sequence $sequence) {}

    /**
     * @param  string  $locale  Language of the place names ("en" or "it").
     */
    public function __invoke(User $owner, string $name, string $locale): Household
    {
        return DB::transaction(function () use ($owner, $name, $locale): Household {
            $household = Household::create(['name' => $name]);
            $household = Household::whereKey($household->getKey())->lockForUpdate()->firstOrFail();

            $household->members()->attach($owner->getKey(), ['role' => 'owner', 'joined_at' => now()]);

            foreach (self::PLACES as $position => $type) {
                $household->places()->create([
                    'id' => (string) Str::uuid(),
                    'name' => __('comelo.places.'.$type, [], $locale),
                    'type' => $type,
                    'position' => $position,
                    'seq' => $this->sequence->next($household),
                ]);
            }

            return $household;
        });
    }
}
