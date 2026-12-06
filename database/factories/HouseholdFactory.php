<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Household>
 */
class HouseholdFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'last_seq' => 0,
        ];
    }

    /** Attach the given user as the owner of the household. */
    public function withOwner(User $user): static
    {
        return $this->afterCreating(function (Household $household) use ($user) {
            $household->members()->attach($user->id, ['role' => 'owner', 'joined_at' => now()]);
        });
    }
}
