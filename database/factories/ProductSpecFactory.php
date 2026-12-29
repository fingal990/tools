<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Defaults to the indoor P4.81 rental cabinet from the reference quotation.
 *
 * @extends Factory<ProductSpec>
 */
class ProductSpecFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'model' => 'ISR-P4.81-500x500',
            'pixel_pitch' => '4.81',
            'led_type' => 'SMD2020',
            'encapsulation' => 'SMD',
            'environment' => 'indoor',
            'module_width' => 250,
            'module_height' => 250,
            'cabinet_width' => 500,
            'cabinet_height' => 500,
            'cabinet_weight' => '8',
            'max_power' => 640,
            'avg_power' => 200,
            'brightness' => '500-700 cd/sqm, adjustable',
            'refresh_rate' => '>3840 Hz',
            'ip_rating' => 'IP30',
            'service_access' => 'Front service (magnetic modules) or rear service',
        ];
    }

    public function pitch(float $pitch): static
    {
        return $this->state(['pixel_pitch' => (string) $pitch, 'model' => null]);
    }
}
