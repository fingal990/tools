<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['name' => 'Canvas Backpack', 'sku' => 'CANVAS-BAG', 'price' => '19.99', 'quantity' => '5', 'is_active' => '1', ...$overrides];
    }

    public function test_catalog_pages_render(): void
    {
        $product = Product::factory()->create(['name' => 'Rain Jacket', 'name_zh' => '雨衣']);

        $this->get('/admin/products')->assertOk()->assertSee('雨衣')->assertSee('Rain Jacket');
        $this->get('/admin/products/create')->assertOk()->assertSee('adminProductSetupStart')->assertSee('第 1 步，共 6 步');
        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('adminStudio')->assertSee('资料完整度')->assertSee('Rain Jacket');
        $this->get('/admin')->assertSee(route('admin.products.create'), false);
    }

    public function test_admin_can_create_a_product_with_a_dollar_price(): void
    {
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();

        $this->post('/admin/products', $this->form([
            'sku' => 'BAG-001',
            'compare_at_price' => '29.50',
            'quantity' => '12',
            'weight' => '800',
            'brand_id' => $brand->id,
            'categories' => [$category->id],
            'sale_percent' => '15',
        ]))->assertSessionHasNoErrors();

        $product = Product::query()->where('sku', 'BAG-001')->firstOrFail();
        $this->assertSame('canvas-backpack', $product->slug);
        $this->assertSame(1999, $product->price);
        $this->assertSame(2950, $product->compare_at_price);
        $this->assertSame(12, $product->quantity);
        $this->assertSame(800, $product->weight);
        $this->assertSame(15, $product->sale_percent);
        $this->assertTrue($product->brand->is($brand));
        $this->assertTrue($product->categories->contains($category));
    }

    public function test_product_form_validates_required_fields_and_unique_sku(): void
    {
        Product::factory()->create(['sku' => 'TAKEN']);

        $this->post('/admin/products', ['name' => '', 'price' => '', 'sku' => 'TAKEN', 'sale_percent' => '95', 'images' => ['../../.env']])
            ->assertSessionHasErrors(['name', 'price', 'sku', 'sale_percent', 'images.0']);
    }

    public function test_the_edit_page_shows_prices_in_dollars(): void
    {
        $product = Product::factory()->create(['price' => 2500]);

        $this->get("/admin/products/{$product->id}/edit")->assertSee('value="25.00"', false);
    }

    public function test_images_are_stored_in_the_chosen_order(): void
    {
        $main = app(MediaLibrary::class)->store(UploadedFile::fake()->image('main.jpg'));
        $side = app(MediaLibrary::class)->store(UploadedFile::fake()->image('side.jpg'));

        $this->post('/admin/products', $this->form(['images' => [$side->path, $main->path]]))->assertSessionHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame([$side->path, $main->path], $product->images);
        $this->get("/admin/products/{$product->id}/edit")->assertSee('side.jpg')->assertSee('main.jpg');

        // 全部移除时提交的是一个空值
        $this->put("/admin/products/{$product->id}", $this->form(['images' => ['']]))->assertSessionHasNoErrors();
        $this->assertSame([], $product->fresh()->images);

        $this->post('/admin/products', $this->form(['name' => 'Too many', 'images' => array_fill(0, 11, $main->path)]))->assertSessionHasErrors('images');
    }

    public function test_variants_are_synced_with_their_options(): void
    {
        $product = Product::factory()->create();
        $keep = ProductVariant::factory()->for($product)->create(['name' => 'Small', 'sku' => 'S-1']);
        $drop = ProductVariant::factory()->for($product)->create(['name' => 'Old']);

        $this->put("/admin/products/{$product->id}", $this->form([
            'variants' => [
                ['name' => 'Large', 'name_zh' => '大号', 'sku' => 'L-1', 'price' => '24.00', 'quantity' => '3', 'options' => [['key' => 'Size', 'value' => 'L'], ['key' => '', 'value' => '']]],
                ['id' => $keep->id, 'name' => 'Small', 'sku' => 'S-1', 'price' => '', 'quantity' => '7', 'options' => [['key' => 'Size', 'value' => 'S']]],
            ],
        ]))->assertRedirect("/admin/products/{$product->id}/edit")->assertSessionHasNoErrors();

        $variants = $product->fresh()->variants;
        $this->assertSame(['Large', 'Small'], $variants->pluck('name')->all());
        $this->assertSame(['Size' => 'L'], $variants[0]->options);
        $this->assertSame(2400, $variants[0]->price);
        $this->assertNull($variants[1]->price);
        $this->assertSame($keep->id, $variants[1]->id);
        $this->assertModelMissing($drop);

        $this->get("/admin/products/{$product->id}/edit")->assertSee('大号');
    }

    public function test_variant_skus_must_be_unique(): void
    {
        ProductVariant::factory()->create(['sku' => 'USED']);
        $product = Product::factory()->create();

        $this->put("/admin/products/{$product->id}", $this->form([
            'variants' => [
                ['name' => 'A', 'sku' => 'USED', 'quantity' => '1'],
                ['name' => 'B', 'sku' => 'dup', 'quantity' => '1'],
                ['name' => 'C', 'sku' => 'DUP', 'quantity' => '1'],
            ],
        ]))->assertSessionHasErrors(['variants.0.sku', 'variants.1.sku', 'variants.2.sku']);
    }

    public function test_the_list_filters_and_toggles(): void
    {
        $category = Category::factory()->create();
        $low = Product::factory()->create(['name' => 'Nearly Gone', 'quantity' => 1, 'is_featured' => false]);
        $plenty = Product::factory()->create(['name' => 'Plenty Left', 'quantity' => 50, 'is_active' => false]);
        $plenty->categories()->attach($category);
        $withVariants = Product::factory()->create(['name' => 'Variant Low', 'quantity' => 0]);
        ProductVariant::factory()->for($withVariants)->create(['quantity' => 100]);
        ProductVariant::factory()->for($withVariants)->create(['quantity' => 2]);

        $this->get('/admin/products?tab=low_stock')->assertSee('Nearly Gone')->assertSee('Variant Low')->assertDontSee('Plenty Left');
        $this->get('/admin/products?tab=inactive')->assertSee('Plenty Left')->assertDontSee('Nearly Gone');
        $this->get('/admin/products?category='.$category->id)->assertSee('Plenty Left')->assertDontSee('Nearly Gone');
        $this->get('/admin/products?q=nearly')->assertSee('Nearly Gone')->assertDontSee('Plenty Left');

        $this->patchJson("/admin/products/{$low->id}/toggle", ['field' => 'is_featured', 'value' => true])->assertOk();
        $this->assertTrue($low->fresh()->is_featured);
        $this->patchJson("/admin/products/{$low->id}/toggle", ['field' => 'price', 'value' => true])->assertUnprocessable();

        $this->post('/admin/products/bulk-destroy', ['ids' => [$low->id, $plenty->id]])->assertSessionHas('success');
        $this->assertSame(1, Product::query()->count());
    }

    public function test_an_empty_list_offers_the_first_product_only_to_admins_who_can_create(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get('/admin/products')->assertOk()->assertSee('还没有商品')->assertSee('添加第一个商品');

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ProductsView])->create(), 'admin');
        $this->get('/admin/products')->assertOk()->assertSee('还没有商品')->assertDontSee('添加第一个商品');
    }

    public function test_a_filtered_empty_list_offers_to_clear_the_filter(): void
    {
        Product::factory()->create(['name' => 'Rain Jacket']);

        $this->get('/admin/products?q=no-such-product')->assertOk()
            ->assertDontSee('Rain Jacket')
            ->assertSee('没有符合条件的记录')
            ->assertSee('href="'.url('/admin/products').'"', false)
            ->assertSee('清除筛选')
            ->assertDontSee('添加第一个商品');
    }

    public function test_the_delete_button_on_the_edit_page_deletes_the_product(): void
    {
        $product = Product::factory()->create();
        $html = $this->get("/admin/products/{$product->id}/edit")->assertOk()->getContent();

        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);

        $button = $xpath->query('//button[@type="submit"][normalize-space(.)="删除商品"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $button);
        $form = $xpath->query('//form[@id="'.$button->getAttribute('form').'"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $form);
        $this->assertSame(route('admin.products.destroy', $product), $form->getAttribute('action'));
        // 浏览器忽略已打开的表单里面的 <form>（<template> 里的除外），删除表单的 DELETE 就会并进商品表单
        do {
            $html = preg_replace('/<template\b[^>]*>(?:(?!<template\b)[\s\S])*?<\/template>/', '', $html, -1, $removed);
        } while ($removed > 0);
        $start = strpos($html, '<form id="product-form"');
        $this->assertStringNotContainsString('<form', substr($html, $start + 1, strpos($html, '</form>', $start) - $start - 1));
        $method = $xpath->query('.//input[@name="_method"]', $form)->item(0)?->getAttribute('value');

        // 和浏览器一样提交这个表单
        $this->post($form->getAttribute('action'), ['_method' => $method])->assertRedirect(route('admin.products.index'));
        $this->assertModelMissing($product);
    }

    public function test_fulfillment_staff_cannot_edit_products(): void
    {
        $product = Product::factory()->create();
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin/products')->assertForbidden();
        $this->put("/admin/products/{$product->id}", $this->form())->assertForbidden();
        $this->get('/admin')->assertDontSee(route('admin.products.create'), false);
    }
}
