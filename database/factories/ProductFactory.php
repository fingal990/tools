<?php

namespace Database\Factories;

use App\Enums\StockStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucwords(fake()->unique()->words(3, true)),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####-??')),
            'short_description' => fake()->sentence(12),
            'description' => '<p>'.implode('</p><p>', fake()->paragraphs(3)).'</p>',
            'price' => fake()->numberBetween(500, 50000),
            'quantity' => fake()->numberBetween(0, 100),
            'weight' => fake()->numberBetween(100, 3000),
            'is_active' => true,
            'is_featured' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes) => ['is_featured' => true]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => ['quantity' => 0]);
    }

    /**
     * Not sold from stock: any quantity can be ordered.
     */
    public function madeToOrder(): static
    {
        return $this->state(fn (array $attributes) => ['stock_status' => StockStatus::MadeToOrder, 'quantity' => 0]);
    }
}
