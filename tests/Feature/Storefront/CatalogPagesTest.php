<?php

namespace Tests\Feature\Storefront;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_shows_featured_and_new_products_but_not_hidden_ones(): void
    {
        Product::factory()->featured()->create(['name' => 'Featured Hoodie']);
        Product::factory()->create(['name' => 'Plain Tee']);
        Product::factory()->inactive()->featured()->create(['name' => 'Secret Jacket']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Featured products')
            ->assertSee('Featured Hoodie')
            ->assertSee('Plain Tee')
            ->assertDontSee('Secret Jacket');
    }

    public function test_navigation_lists_active_top_level_categories(): void
    {
        $clothing = Category::factory()->create(['name' => 'Clothing']);
        Category::factory()->create(['name' => 'Hoodies', 'parent_id' => $clothing->id]);
        Category::factory()->inactive()->create(['name' => 'Hidden Section']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Clothing')
            ->assertSee('Hoodies')
            ->assertDontSee('Hidden Section');
    }

    public function test_category_page_lists_products_from_the_category_and_its_children(): void
    {
        $clothing = Category::factory()->create(['name' => 'Clothing']);
        $hoodies = Category::factory()->create(['name' => 'Hoodies', 'parent_id' => $clothing->id]);
        $kitchen = Category::factory()->create(['name' => 'Kitchen']);

        Product::factory()->create(['name' => 'Linen Shirt'])->categories()->attach($clothing);
        Product::factory()->create(['name' => 'Zip Hoodie'])->categories()->attach($hoodies);
        Product::factory()->inactive()->create(['name' => 'Draft Hoodie'])->categories()->attach($hoodies);
        Product::factory()->create(['name' => 'Chef Knife'])->categories()->attach($kitchen);

        $this->get(route('categories.show', $clothing))
            ->assertOk()
            ->assertSee('Linen Shirt')
            ->assertSee('Zip Hoodie')
            ->assertDontSee('Draft Hoodie')
            ->assertDontSee('Chef Knife')
            ->assertSee('2 Products');
    }

    public function test_category_page_sorts_by_price(): void
    {
        $category = Category::factory()->create();

        foreach (['Mid Item' => 2000, 'Cheap Item' => 1000, 'Pricey Item' => 3000] as $name => $price) {
            Product::factory()->create(['name' => $name, 'price' => $price])->categories()->attach($category);
        }

        $this->get(route('categories.show', [$category, 'sort' => 'price_asc']))
            ->assertSeeInOrder(['Cheap Item', 'Mid Item', 'Pricey Item']);

        $this->get(route('categories.show', [$category, 'sort' => 'price_desc']))
            ->assertSeeInOrder(['Pricey Item', 'Mid Item', 'Cheap Item']);
    }

    public function test_hidden_categories_return_404(): void
    {
        $category = Category::factory()->inactive()->create();

        $this->get(route('categories.show', $category))->assertNotFound();
    }

    public function test_product_page_shows_details_variants_and_structured_data(): void
    {
        $brand = Brand::factory()->create(['name' => 'Northwind']);
        $category = Category::factory()->create(['name' => 'Jackets']);
        $product = Product::factory()->for($brand)->create([
            'name' => 'Rain Jacket',
            'price' => 4999,
            'compare_at_price' => 6999,
            'description' => '<p>Waterproof shell.</p>',
        ]);
        $product->categories()->attach($category);
        ProductVariant::factory()->for($product)->create(['name' => 'Size M', 'quantity' => 3]);
        ProductVariant::factory()->for($product)->create(['name' => 'Size L', 'quantity' => 0, 'price' => 5499]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Rain Jacket')
            ->assertSee('Northwind')
            ->assertSee('$49.99')
            ->assertSee('$69.99')
            ->assertSee('Size M')
            ->assertSee('Size L')
            ->assertSee('$54.99')
            ->assertSee('Waterproof shell.')
            ->assertSee('Jackets')
            ->assertSee('"@type":"Product"', false)
            ->assertSee('In stock');
    }

    public function test_brands_switched_off_in_the_admin_are_not_shown_on_the_product_page(): void
    {
        $brand = Brand::factory()->create(['name' => 'Northwind']);
        $product = Product::factory()->for($brand)->create(['name' => 'Rain Jacket']);

        $this->get(route('products.show', $product))->assertOk()->assertSee('Northwind')->assertSee('"@type":"Brand"', false);

        $brand->update(['is_active' => false]);

        $this->get(route('products.show', $product))->assertOk()
            ->assertSee('Rain Jacket')
            ->assertDontSee('Northwind')
            ->assertDontSee('"@type":"Brand"', false);
    }

    public function test_product_description_html_is_sanitized(): void
    {
        $product = Product::factory()->create([
            'description' => '<p>Safe text</p><script>alert("xss")</script><img src="x" onerror="alert(1)">',
        ]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Safe text')
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('onerror', false);
    }

    public function test_hidden_products_return_404(): void
    {
        $product = Product::factory()->inactive()->create();

        $this->get(route('products.show', $product))->assertNotFound();
    }

    public function test_unknown_slugs_return_404(): void
    {
        $this->get('/product/does-not-exist')->assertNotFound();
        $this->get('/category/does-not-exist')->assertNotFound();
    }
}
