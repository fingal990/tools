<?php

namespace Database\Factories;

use App\Models\SpecTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpecTemplate>
 */
class SpecTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'uses_led_specs' => false,
            'uses_quote_components' => false,
            'sort_order' => 10,
        ];
    }

    public function cabinet(): static
    {
        return $this->state(['uses_led_specs' => true, 'uses_quote_components' => true]);
    }
}
