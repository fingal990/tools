<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => ucwords(fake()->unique()->words(2, true)),
            'content' => '<p>'.fake()->paragraph().'</p>',
            'is_published' => true,
            'show_in_footer' => true,
            'sort_order' => 0,
        ];
    }

    public function contact(): static
    {
        return $this->state(fn (array $attributes) => ['slug' => 'contact', 'title' => 'Contact Us', 'template' => 'contact', 'footer_group' => 'service']);
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => ['is_published' => false]);
    }
}
