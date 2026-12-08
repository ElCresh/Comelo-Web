<?php

namespace Database\Factories;

use App\Models\Household;
use App\Models\Item;
use App\Models\Place;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    public function definition(): array
    {
        // Product and place default to new rows of the item's household (given or created).
        return [
            'id' => (string) Str::uuid(),
            'household_id' => Household::factory(),
            'product_id' => fn (array $attributes) => Product::factory()->state(['household_id' => $attributes['household_id']]),
            'place_id' => fn (array $attributes) => Place::factory()->state(['household_id' => $attributes['household_id']]),
            'count' => 1,
            'expiry_date' => null,
            'expiry_month_only' => false,
            'counts_pieces' => false,
            'created_at' => now(),
            'seq' => 1,
        ];
    }
}
