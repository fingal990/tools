<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_catalog_pages_render(): void
    {
        $product = Product::factory()->create();

        $this->get(ProductResource::getUrl('index'))->assertOk();
        $this->get(ProductResource::getUrl('create'))->assertOk();
        $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk();
        $this->get(CategoryResource::getUrl('index'))->assertOk();
        $this->get(CategoryResource::getUrl('create'))->assertOk();
        $this->get(BrandResource::getUrl('index'))->assertOk();
    }

    public function test_product_list_shows_products(): void
    {
        $products = Product::factory()->count(3)->create();

        Livewire::test(ListProducts::class)->assertCanSeeTableRecords($products);
    }

    public function test_admin_can_create_a_product_with_a_dollar_price(): void
    {
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Canvas Backpack',
                'sku' => 'BAG-001',
                'price' => '19.99',
                'compare_at_price' => '29.50',
                'quantity' => 12,
                'brand_id' => $brand->id,
                'categories' => [$category->id],
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('sku', 'BAG-001')->firstOrFail();

        $this->assertSame('canvas-backpack', $product->slug);
        $this->assertSame(1999, $product->price);
        $this->assertSame(2950, $product->compare_at_price);
        $this->assertSame(12, $product->quantity);
        $this->assertTrue($product->categories->contains($category));
    }

    public function test_product_form_validates_required_fields_and_unique_sku(): void
    {
        Product::factory()->create(['sku' => 'TAKEN']);

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => '', 'price' => null, 'sku' => 'TAKEN'])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'price' => 'required', 'sku' => 'unique']);
    }

    public function test_edit_form_shows_price_in_dollars(): void
    {
        $product = Product::factory()->create(['price' => 2500]);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertFormSet(['price' => 25]);
    }

    public function test_admin_can_create_a_sub_category(): void
    {
        $parent = Category::factory()->create(['name' => 'Clothing']);

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Rain Jackets',
                'parent_id' => $parent->id,
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = Category::query()->where('slug', 'rain-jackets')->firstOrFail();

        $this->assertTrue($category->parent->is($parent));
    }
}
