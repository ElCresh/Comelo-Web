<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'household_id' => Household::factory(),
            'barcode' => null,
            'name' => fake()->words(2, true),
            'seq' => 1,
        ];
    }
}
