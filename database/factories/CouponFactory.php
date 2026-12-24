<?php

namespace Database\Factories;

use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SAVE##??')),
            'name' => '10% off',
            'type' => CouponType::Percent,
            'value' => 10,
            'is_automatic' => false,
            'once_per_customer' => false,
            'is_active' => true,
        ];
    }

    public function fixed(int $cents): static
    {
        return $this->state(fn (array $attributes) => ['type' => CouponType::Fixed, 'value' => $cents]);
    }

    public function freeShipping(): static
    {
        return $this->state(fn (array $attributes) => ['type' => CouponType::FreeShipping, 'value' => 0]);
    }

    public function automatic(): static
    {
        return $this->state(fn (array $attributes) => ['code' => null, 'is_automatic' => true]);
    }
}
