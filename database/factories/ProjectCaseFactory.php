<?php

namespace Database\Factories;

use App\Models\ProjectCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectCase>
 */
class ProjectCaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => ucwords(fake()->unique()->words(4, true)),
            'location' => fake()->city(),
            'country' => fake()->randomElement(['US', 'DE', 'AE', 'BR']),
            'year' => fake()->numberBetween(2020, 2026),
            'application' => fake()->randomElement(ProjectCase::APPLICATIONS),
            'screen_spec' => 'P3.91 outdoor rental, 6 m × 3.5 m',
            'summary' => fake()->sentence(14),
            'content' => '<p>'.fake()->paragraph().'</p>',
            'is_active' => true,
            'is_featured' => false,
            'sort_order' => 0,
        ];
    }

    public function featured(): static
    {
        return $this->state(['is_featured' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
