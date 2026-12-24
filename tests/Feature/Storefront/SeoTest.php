<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sitemap_lists_public_pages_only(): void
    {
        $category = Category::factory()->create(['name' => 'Jackets']);
        Category::factory()->inactive()->create(['name' => 'Hidden Things']);
        $product = Product::factory()->create(['name' => 'Rain Jacket']);
        Product::factory()->inactive()->create(['name' => 'Draft Jacket']);
        $page = Page::factory()->create(['title' => 'About Us']);
        Page::factory()->draft()->create(['title' => 'Secret Page']);

        $response = $this->get('/sitemap.xml')->assertOk();

        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));
        $response
            ->assertSee(route('home'), false)
            ->assertSee(route('categories.show', $category), false)
            ->assertSee(route('products.show', $product), false)
            ->assertSee(route('pages.show', $page), false)
            ->assertDontSee('hidden-things')
            ->assertDontSee('draft-jacket')
            ->assertDontSee('secret-page');

        $this->assertNotFalse(simplexml_load_string($response->getContent()), 'The sitemap is valid XML.');
    }

    public function test_robots_txt_points_to_the_sitemap_without_revealing_the_admin(): void
    {
        config(['shop.admin_path' => 'secret-backoffice']);

        $response = $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: '.route('sitemap'))
            ->assertSee('Disallow: /checkout');

        $this->assertStringNotContainsString('secret-backoffice', $response->getContent());
    }

    public function test_product_pages_have_open_graph_tags(): void
    {
        $product = Product::factory()->create(['name' => 'Rain Jacket', 'images' => ['products/rain.jpg']]);

        $this->get(route('products.show', $product))
            ->assertSee('<meta property="og:type" content="product">', false)
            ->assertSee('<meta property="og:title" content="Rain Jacket">', false)
            ->assertSee('products/rain.jpg', false)
            ->assertSee('<link rel="canonical" href="'.route('products.show', $product).'">', false);
    }

    public function test_paginated_pages_keep_the_page_in_the_canonical_url(): void
    {
        $category = Category::factory()->create();

        $this->get(route('categories.show', [$category, 'page' => 2, 'sort' => 'price_asc']))
            ->assertSee('<link rel="canonical" href="'.route('categories.show', $category).'?page=2">', false);
    }

    public function test_private_pages_are_not_indexed(): void
    {
        $this->get('/cart')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/login')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/search?q=test')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('/')->assertDontSee('noindex', false);
    }

    public function test_missing_pages_use_the_store_layout(): void
    {
        $this->get('/product/does-not-exist')
            ->assertNotFound()
            ->assertSee('We could not find that page')
            ->assertSee(config('app.name'));
    }
}
