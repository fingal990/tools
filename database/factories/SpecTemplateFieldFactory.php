<?php

namespace Database\Factories;

use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SpecTemplateField>
 */
class SpecTemplateFieldFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'spec_template_id' => SpecTemplate::factory(),
            'label' => ucfirst(fake()->unique()->words(2, true)),
            'type' => 'text',
            'show_in_compare' => true,
            'is_filterable' => false,
            'sort_order' => 0,
        ];
    }

    /**
     * @param  list<string>  $options
     */
    public function select(array $options, bool $filterable = true): static
    {
        return $this->state(['type' => 'select', 'options' => $options, 'is_filterable' => $filterable]);
    }

    public function number(?string $unit = null): static
    {
        return $this->state(['type' => 'number', 'unit' => $unit]);
    }
}
