<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $size = fake()->randomElement(['S', 'M', 'L', 'XL']);

        return [
            'product_id' => Product::factory(),
            'name' => "Size {$size}",
            'sku' => strtoupper(fake()->unique()->bothify('VAR-####-??')),
            'options' => ['Size' => $size],
            'price' => null,
            'quantity' => fake()->numberBetween(0, 50),
            'sort_order' => 0,
        ];
    }
}
