<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => null,
            'name' => fake()->unique()->words(2, true).' 角色',
            'description' => null,
            'color' => 'gray',
            'is_system' => false,
            'permissions' => [],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    public function permissions(array $permissions): static
    {
        return $this->state(fn () => ['permissions' => $permissions]);
    }
}
