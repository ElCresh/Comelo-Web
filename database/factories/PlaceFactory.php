<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Place;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Place>
 */
class PlaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'household_id' => Household::factory(),
            'name' => fake()->word(),
            'type' => fake()->randomElement(['fridge', 'freezer', 'pantry', 'other']),
            'position' => 0,
            'seq' => 1,
        ];
    }
}
