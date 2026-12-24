<?php

namespace Database\Seeders;

use App\Models\ShippingZone;
use Illuminate\Database\Seeder;

/**
 * Starting shipping zones for the store's target markets:
 *   php artisan db:seed --class=ShippingZoneSeeder
 *
 * The prices are placeholders. Replace them with your carrier rates in
 * the admin panel (Shipping & tax → Shipping zones).
 */
class ShippingZoneSeeder extends Seeder
{
    public function run(): void
    {
        $zones = [
            [
                'name' => 'United States',
                'countries' => ['US'],
                'methods' => [
                    ['name' => 'Standard', 'description' => '5-8 business days', 'base_price' => 599, 'price_per_kg' => 0, 'free_over' => 7500],
                    ['name' => 'Express', 'description' => '2-3 business days', 'base_price' => 1999, 'price_per_kg' => 0, 'free_over' => null],
                ],
            ],
            [
                'name' => 'United Kingdom',
                'countries' => ['GB'],
                'methods' => [
                    ['name' => 'Standard', 'description' => '7-12 business days', 'base_price' => 999, 'price_per_kg' => 300, 'free_over' => 10000],
                ],
            ],
            [
                'name' => 'European Union',
                'countries' => [
                    'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE',
                    'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
                ],
                'methods' => [
                    ['name' => 'Standard', 'description' => '7-14 business days', 'base_price' => 1299, 'price_per_kg' => 400, 'free_over' => 12000],
                ],
            ],
            [
                'name' => 'Japan & South Korea',
                'countries' => ['JP', 'KR'],
                'methods' => [
                    ['name' => 'Standard', 'description' => '5-10 business days', 'base_price' => 1099, 'price_per_kg' => 350, 'free_over' => 10000],
                ],
            ],
            [
                'name' => 'Southeast Asia',
                'countries' => ['BN', 'KH', 'ID', 'LA', 'MY', 'MM', 'PH', 'SG', 'TH', 'TL', 'VN'],
                'methods' => [
                    ['name' => 'Standard', 'description' => '7-15 business days', 'base_price' => 1199, 'price_per_kg' => 400, 'free_over' => 10000],
                ],
            ],
        ];

        foreach ($zones as $sort => $data) {
            $zone = ShippingZone::query()->updateOrCreate(
                ['name' => $data['name']],
                ['countries' => $data['countries'], 'is_rest_of_world' => false, 'sort_order' => $sort],
            );

            foreach ($data['methods'] as $methodSort => $method) {
                $zone->methods()->updateOrCreate(
                    ['name' => $method['name']],
                    [...$method, 'is_active' => true, 'sort_order' => $methodSort],
                );
            }
        }
    }
}
