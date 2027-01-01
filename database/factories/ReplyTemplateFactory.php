<?php

namespace Database\Factories;

use App\Models\ReplyTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReplyTemplate>
 */
class ReplyTemplateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => '样品报价',
            'subject' => 'Sample price for {customer_name}',
            'body' => "Dear {customer_name},\n\nHere is the price for a sample cabinet.\n\nBest regards,",
            'is_active' => true,
            'sort' => 100,
        ];
    }
}
