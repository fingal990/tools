<?php

namespace Tests\Feature\Storefront;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Page;
use App\Models\Product;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 独立 SEO 设置：首页、分类、单品、页面、博客各自的 Title / Keywords / Description，以及商品图片 Alt。
 */
class SeoFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_tdk_and_organization_data(): void
    {
        $this->get('/')->assertSee('<title>My Store</title>', false)->assertDontSee('name="keywords"', false);

        app(StoreSettings::class)->save([
            'home_meta_title' => 'LED Display Screens Factory',
            'home_meta_keywords' => 'led display, rental led screen',
            'home_meta_description' => 'Rental, fixed and transparent LED screens.',
            'contact_email' => 'info@example.com',
        ]);

        $this->get('/')
            ->assertSee('<title>LED Display Screens Factory</title>', false)
            ->assertSee('<meta name="keywords" content="led display, rental led screen">', false)
            ->assertSee('<meta name="description" content="Rental, fixed and transparent LED screens.">', false)
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('info@example.com');
    }

    public function test_each_page_type_has_its_own_tdk(): void
    {
        $category = Category::factory()->create(['name' => 'Rental', 'meta_title' => 'Rental LED Screens', 'meta_keywords' => 'rental led']);
        $product = Product::factory()->create(['meta_title' => 'P3.91 Cabinet Price', 'meta_keywords' => 'p3.91 led', 'meta_description' => 'Cheap P3.91.']);
        $product->categories()->attach($category);
        $page = Page::factory()->create(['title' => 'About Us', 'meta_title' => 'About Our Factory', 'meta_keywords' => 'led factory']);
        $post = BlogPost::factory()->create(['title' => 'How to choose pitch', 'meta_title' => 'Pixel Pitch Guide', 'meta_keywords' => 'pixel pitch']);

        $this->get(route('categories.show', $category))->assertSee('<title>Rental LED Screens | My Store</title>', false)->assertSee('content="rental led"', false);
        $this->get(route('products.show', $product))
            ->assertSee('<title>P3.91 Cabinet Price | My Store</title>', false)
            ->assertSee('content="p3.91 led"', false)
            ->assertSee('"@type":"BreadcrumbList"', false);
        $this->get(route('pages.show', $page))->assertSee('<title>About Our Factory | My Store</title>', false)->assertSee('content="led factory"', false);
        $this->get(route('blog.show', $post))->assertSee('<title>Pixel Pitch Guide | My Store</title>', false)->assertSee('content="pixel pitch"', false);
    }

    public function test_product_image_alts_are_saved_and_used(): void
    {
        Storage::fake(MediaFile::DISK);
        Storage::disk(MediaFile::DISK)->put('products/a.jpg', 'x');
        Storage::disk(MediaFile::DISK)->put('products/b.jpg', 'x');
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->post('/admin/products', [
            'name' => 'P2.6 Cabinet', 'sku' => 'P2.6-CAB', 'price' => '300', 'is_active' => '1',
            'images' => ['products/a.jpg', 'products/b.jpg'], 'image_alts' => ['', 'Rear view of the P2.6 cabinet'],
            'meta_keywords' => 'p2.6 led cabinet',
        ])->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame([null, 'Rear view of the P2.6 cabinet'], $product->image_alts);
        $this->assertSame('p2.6 led cabinet', $product->meta_keywords);

        $this->get("/admin/products/{$product->id}/edit")->assertSee('Rear view of the P2.6 cabinet')->assertSee('name="image_alts[]"', false);

        $this->get(route('products.show', $product))
            ->assertSee('alt="P2.6 Cabinet"', false)
            ->assertSee('alt="Rear view of the P2.6 cabinet"', false);

        // Without any alt text the column stays empty.
        $this->put("/admin/products/{$product->id}", ['name' => 'P2.6 Cabinet', 'sku' => 'P2.6-CAB', 'price' => '300', 'images' => ['products/a.jpg'], 'image_alts' => ['']]);
        $this->assertNull($product->fresh()->image_alts);
    }
}
