<?php

namespace Database\Factories;

use App\Models\MenuItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'link',
            'label' => ucfirst(fake()->word()),
            'url' => '/'.fake()->slug(2),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function route(string $key): static
    {
        return $this->state(['type' => 'route', 'route_key' => $key, 'url' => null, 'label' => null]);
    }

    public function target(string $type, int $id): static
    {
        return $this->state(['type' => $type, 'target_id' => $id, 'url' => null, 'label' => null]);
    }
}
