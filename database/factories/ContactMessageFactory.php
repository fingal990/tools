<?php

namespace Database\Factories;

use App\Enums\InquiryStatus;
use App\Models\ContactMessage;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'order_number' => null,
            'message' => fake()->paragraph(),
            'ip' => fake()->ipv4(),
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Safari/605.1.15',
        ];
    }

    public function status(InquiryStatus $status): static
    {
        return $this->state(fn () => ['status' => $status, 'last_activity_at' => $status === InquiryStatus::New ? null : now()->subHour()]);
    }

    public function product(?Product $product = null): static
    {
        return $this->state(fn () => ['source' => ContactMessage::SOURCE_PRODUCT, 'product_id' => $product?->id ?? Product::factory()]);
    }
}
