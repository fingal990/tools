<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 产品中心 /products：全部在售商品、筛选和排序，首屏和 SEO 来自店铺设置。
 */
class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_product_center_lists_every_active_product(): void
    {
        $category = Category::factory()->create(['name' => 'Rental LED']);
        Category::factory()->inactive()->create(['name' => 'Retired line']);
        Product::factory()->create(['name' => 'Indoor Panel P2.6']);
        Product::factory()->create(['name' => 'Outdoor Panel P10']);
        Product::factory()->inactive()->create(['name' => 'Draft Panel']);

        $this->get('/products')
            ->assertOk()
            ->assertSee('<title>Products | '.config('app.name').'</title>', false)
            ->assertSee('<h1 class="mt-4 text-3xl font-extrabold tracking-tight sm:text-5xl">Products</h1>', false)
            ->assertSee('Indoor Panel P2.6')
            ->assertSee('Outdoor Panel P10')
            ->assertDontSee('Draft Panel')
            ->assertSee(route('categories.show', $category), false)
            ->assertDontSee('Retired line');
    }

    public function test_the_product_center_can_be_filtered_and_sorted(): void
    {
        $fine = Product::factory()->create(['name' => 'Fine Pitch Wall', 'price' => 900]);
        $coarse = Product::factory()->create(['name' => 'Coarse Billboard', 'price' => 300]);
        ProductSpec::factory()->create(['product_id' => $fine->id, 'pixel_pitch' => 1.5, 'environment' => 'indoor']);
        ProductSpec::factory()->create(['product_id' => $coarse->id, 'pixel_pitch' => 10, 'environment' => 'outdoor']);

        $this->get('/products?environment[]=indoor')->assertOk()->assertSee('Fine Pitch Wall')->assertDontSee('Coarse Billboard');

        $this->get('/products?sort=price_asc')->assertOk()->assertSeeInOrder(['Coarse Billboard', 'Fine Pitch Wall']);
    }

    public function test_the_header_and_seo_come_from_the_settings(): void
    {
        app(StoreSettings::class)->save([
            'products_hero_title' => 'LED Display Products',
            'products_hero_subtitle' => 'Indoor, outdoor and rental screens.',
            'products_hero_button_text' => 'Get a price',
            'products_hero_button_link' => '/quote',
            'products_meta_title' => 'Buy LED Screens Factory Direct',
            'products_meta_keywords' => 'led screen, video wall',
            'products_meta_description' => 'All our LED displays.',
        ]);

        $this->get('/products')
            ->assertOk()
            ->assertSee('<title>Buy LED Screens Factory Direct</title>', false)
            ->assertSee('<meta name="keywords" content="led screen, video wall">', false)
            ->assertSee('<meta name="description" content="All our LED displays.">', false)
            ->assertSee('LED Display Products')
            ->assertSee('Indoor, outdoor and rental screens.')
            ->assertSee('href="/quote"', false)
            ->assertSee('Get a price');
    }

    public function test_the_product_center_is_in_the_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('products.index').'</loc>', false);
    }
}
