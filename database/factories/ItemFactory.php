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
        // Product and place always belong to the same household as the item.
        $household = Household::factory()->create();

        return [
            'id' => (string) Str::uuid(),
            'household_id' => $household->id,
            'product_id' => Product::factory()->for($household),
            'place_id' => Place::factory()->for($household),
            'count' => 1,
            'expiry_date' => null,
            'expiry_month_only' => false,
            'created_at' => now(),
            'seq' => 1,
        ];
    }
}
