<?php

namespace Database\Factories;

use App\Models\ShippingZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShippingZone>
 */
class ShippingZoneFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'United States',
            'countries' => ['US'],
            'is_rest_of_world' => false,
            'sort_order' => 0,
        ];
    }

    public function restOfWorld(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Rest of world',
            'countries' => [],
            'is_rest_of_world' => true,
        ]);
    }
}
