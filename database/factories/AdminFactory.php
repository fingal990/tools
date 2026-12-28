<?php

namespace Database\Factories;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'role_id' => fn () => RolePreset::Owner->role()->id,
            'remember_token' => Str::random(10),
        ];
    }

    public function role(RolePreset $preset): static
    {
        return $this->state(fn () => ['role_id' => $preset->role()->id]);
    }

    /**
     * 挂到一个只有这些权限的自定义角色上（依赖会自动补上「查看」）。
     *
     * @param  list<string|AdminPermission>  $permissions
     */
    public function withPermissions(array $permissions): static
    {
        return $this->state(fn () => [
            'role_id' => Role::factory()->permissions(AdminPermission::normalize($permissions))->create()->id,
        ]);
    }

    /**
     * Indicate that the admin account is disabled.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
