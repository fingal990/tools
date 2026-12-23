<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

/**
 * Sample catalog for local development:
 *   php artisan db:seed --class=DemoCatalogSeeder
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $brands = Brand::factory()->count(5)->create();

        $tree = [
            'Clothing' => ['T-Shirts', 'Hoodies', 'Jackets'],
            'Accessories' => ['Bags', 'Hats'],
            'Home' => ['Kitchen', 'Decor'],
        ];

        foreach ($tree as $parentName => $childNames) {
            $parent = Category::factory()->create(['name' => $parentName]);

            foreach ($childNames as $index => $childName) {
                $child = Category::factory()->create([
                    'name' => $childName,
                    'parent_id' => $parent->id,
                    'sort_order' => $index,
                ]);

                Product::factory()
                    ->count(8)
                    ->sequence(fn ($sequence) => [
                        'brand_id' => $brands->random()->id,
                        'is_featured' => $sequence->index < 2,
                    ])
                    ->create()
                    ->each(function (Product $product) use ($child): void {
                        $product->categories()->attach($child);

                        if ($product->id % 3 === 0) {
                            foreach (['S', 'M', 'L'] as $sort => $size) {
                                ProductVariant::factory()->for($product)->create([
                                    'name' => "Size {$size}",
                                    'options' => ['Size' => $size],
                                    'sort_order' => $sort,
                                ]);
                            }
                        }
                    });
            }
        }
    }
}
