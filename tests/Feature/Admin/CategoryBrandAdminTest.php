<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryBrandAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    public function test_catalog_pages_render(): void
    {
        $category = Category::factory()->create(['name' => 'Clothing', 'name_zh' => '服装']);
        $brand = Brand::factory()->create(['name' => 'Northwind']);
        Product::factory()->for($brand)->create()->categories()->attach($category);

        $this->get('/admin/categories')->assertOk()->assertSee('Clothing')
            ->assertViewHas('items', fn (array $items) => $items[0]['name'] === '服装' && $items[0]['sub'] === 'Clothing' && $items[0]['products'] === 1);
        $this->get('/admin/categories/create')->assertOk()->assertSee('上级分类');
        $this->get("/admin/categories/{$category->id}/edit")->assertOk();
        $this->get('/admin/brands')->assertOk()->assertSee('Northwind');
        $this->get('/admin/brands/create')->assertOk()->assertSee('从文件管理器选择');
        $this->get("/admin/brands/{$brand->id}/edit")->assertOk();
    }

    public function test_admin_can_create_a_sub_category(): void
    {
        $parent = Category::factory()->create(['name' => 'Clothing']);

        $this->post('/admin/categories', ['name' => 'Rain Jackets', 'name_zh' => '雨衣', 'parent_id' => $parent->id, 'sort_order' => 1, 'is_active' => '1'])
            ->assertRedirect('/admin/categories')
            ->assertSessionHasNoErrors();

        $category = Category::query()->where('slug', 'rain-jackets')->firstOrFail();
        $this->assertTrue($category->parent->is($parent));
        $this->assertSame('雨衣', $category->name_zh);
        $this->get('/admin/categories')->assertViewHas('items', fn (array $items) => $items[1]['id'] === $category->id && $items[1]['depth'] === 1);
    }

    public function test_a_category_cannot_move_under_itself_or_its_children(): void
    {
        $top = Category::factory()->create(['name' => 'Top']);
        $child = Category::factory()->create(['name' => 'Child', 'parent_id' => $top->id]);
        $grandchild = Category::factory()->create(['name' => 'Grandchild', 'parent_id' => $child->id]);

        $this->get("/admin/categories/{$top->id}/edit")->assertOk()->assertDontSee('— Child');

        foreach ([$top, $child, $grandchild] as $target) {
            $this->put("/admin/categories/{$top->id}", ['name' => 'Top', 'parent_id' => $target->id])->assertSessionHasErrors('parent_id');
        }

        $this->put("/admin/categories/{$grandchild->id}", ['name' => 'Grandchild', 'parent_id' => $top->id, 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($top->id, $grandchild->fresh()->parent_id);
    }

    public function test_brand_logos_must_come_from_the_file_manager(): void
    {
        $this->post('/admin/brands', ['name' => 'Northwind', 'logo' => '../../.env'])->assertSessionHasErrors('logo');
        $this->post('/admin/brands', ['name' => 'Northwind', 'logo' => 'media/missing.png'])->assertSessionHasErrors('logo');

        $logo = app(MediaLibrary::class)->store(UploadedFile::fake()->image('logo.png'));
        $pdf = app(MediaLibrary::class)->store(UploadedFile::fake()->create('guide.pdf', 10, 'application/pdf'));
        $this->post('/admin/brands', ['name' => 'Northwind', 'logo' => $pdf->path])->assertSessionHasErrors('logo');

        $this->post('/admin/brands', ['name' => 'Northwind', 'logo' => $logo->path, 'is_active' => '1'])->assertSessionHasNoErrors();

        $brand = Brand::query()->sole();
        $this->assertSame($logo->path, $brand->logo);
        $this->assertSame('northwind', $brand->slug);
        $this->get("/admin/brands/{$brand->id}/edit")->assertSee('logo.png');
    }

    public function test_toggles_save_only_allowed_fields(): void
    {
        $brand = Brand::factory()->create(['is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);

        $this->patchJson("/admin/brands/{$brand->id}/toggle", ['field' => 'is_active', 'value' => false])->assertOk()->assertJsonPath('value', false);
        $this->assertFalse($brand->fresh()->is_active);

        $this->patchJson("/admin/categories/{$category->id}/toggle", ['field' => 'name', 'value' => true])->assertUnprocessable();
        $this->patchJson("/admin/categories/{$category->id}/toggle", ['field' => 'is_active', 'value' => false])->assertOk();
        $this->assertFalse($category->fresh()->is_active);
    }

    public function test_bulk_delete(): void
    {
        $brands = Brand::factory()->count(3)->create();
        $product = Product::factory()->for($brands[0])->create();

        $this->post('/admin/brands/bulk-destroy', ['ids' => [$brands[0]->id, $brands[1]->id]])->assertSessionHas('success', '已删除 2 个品牌。');
        $this->assertSame(1, Brand::query()->count());
        $this->assertNull($product->fresh()->brand_id);

        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $this->post('/admin/categories/bulk-destroy', ['ids' => [$parent->id]])->assertRedirect('/admin/categories');
        $this->assertNull($child->fresh()->parent_id);
    }

    public function test_the_brand_edit_page_counts_its_products_and_links_to_them(): void
    {
        $brand = Brand::factory()->create(['name' => 'Northwind']);
        Product::factory()->for($brand)->create(['name' => 'Northwind Panel']);
        Product::factory()->for($brand)->create(['name' => 'Northwind Cabinet']);
        Product::factory()->for(Brand::factory())->create(['name' => 'Other Panel']);
        $productsUrl = route('admin.products.index', ['brand' => $brand->id]);

        $this->get(route('admin.brands.edit', $brand))->assertOk()
            ->assertSee('关联商品')
            ->assertSee('2 个商品')
            ->assertSee('href="'.$productsUrl.'"', false)
            ->assertDontSee('form="delete-', false);

        // 链接打开的商品列表只有这个品牌的商品
        $this->get($productsUrl)->assertOk()->assertSee('Northwind Panel')->assertSee('Northwind Cabinet')->assertDontSee('Other Panel');

        // 看不了商品列表的管理员只看到数量，没有链接
        $this->actingAs(Admin::factory()->withPermissions(['brands.view', 'brands.update'])->create(), 'admin');
        $this->get(route('admin.brands.edit', $brand))->assertOk()
            ->assertSee('2 个商品')
            ->assertDontSee($productsUrl, false);
    }

    public function test_fulfillment_staff_cannot_manage_the_catalog(): void
    {
        $brand = Brand::factory()->create();
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin/brands')->assertForbidden();
        $this->post('/admin/brands', ['name' => 'X'])->assertForbidden();
        $this->patchJson("/admin/brands/{$brand->id}/toggle", ['field' => 'is_active', 'value' => false])->assertForbidden();
        $this->post('/admin/categories/bulk-destroy', ['ids' => [1]])->assertForbidden();
    }
}
