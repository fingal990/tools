<?php

namespace Database\Factories;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => ucfirst(fake()->words(4, true)),
            'subtitle' => fake()->sentence(),
            'button_text' => 'Learn more',
            'link' => '/quote',
            'image' => 'banners/'.fake()->unique()->slug(2).'.jpg',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
