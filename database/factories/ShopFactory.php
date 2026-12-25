<?php

namespace Database\Factories;

use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'محل '.fake()->unique()->numberBetween(1, 9999),
            'address' => null,
            'phone' => null,
            'is_active' => true,
        ];
    }
}
