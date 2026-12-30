<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\SpecTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSetupTest extends TestCase
{
    use RefreshDatabase;

    private SpecTemplate $cabinet;

    private SpecTemplate $accessory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cabinet = SpecTemplate::preset(SpecTemplate::LED_CABINET);
        $this->accessory = SpecTemplate::preset(SpecTemplate::MODULE_ACCESSORY);
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    public function test_step_one_creates_an_inactive_product_with_the_category_template(): void
    {
        $rental = Category::factory()->create(['name' => 'Rental', 'spec_template_id' => $this->cabinet->id]);
        $indoor = Category::factory()->create(['name' => 'Indoor Rental', 'parent_id' => $rental->id]);

        $this->get('/admin/products/create')->assertOk()
            ->assertViewHas('categoryChoices', fn (array $choices) => collect($choices)->firstWhere('id', $indoor->id)['template_id'] === $this->cabinet->id)
            ->assertViewHas('defaultTemplateId', SpecTemplate::preset(SpecTemplate::OTHER)->id);

        $this->post('/admin/products/setup', ['name' => 'P3.91 Cabinet'])->assertSessionHasErrors(['spec_template_id' => '请选择商品类型（参数模板）。']);
        $this->assertSame(0, Product::query()->count());

        $response = $this->post('/admin/products/setup', ['name' => 'P3.91 Cabinet', 'sku' => 'ISR-P3.91', 'categories' => [$indoor->id], 'spec_template_id' => $this->cabinet->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '商品「P3.91 Cabinet」已创建（未上架），继续填写下一步。');

        $product = Product::query()->sole();
        $this->assertFalse($product->is_active);
        $this->assertSame(0, $product->price);
        $this->assertSame(2, $product->setup_step);
        $this->assertTrue($product->specTemplate->is($this->cabinet));
        $this->assertSame([$indoor->id], $product->categories->modelKeys());
        $response->assertRedirect(route('admin.products.setup', [$product, 2]));
    }

    public function test_each_step_saves_only_its_own_data_and_moves_on(): void
    {
        $product = Product::factory()->create(['name' => 'P3.91', 'spec_template_id' => $this->cabinet->id, 'setup_step' => 2, 'is_active' => false, 'price' => 0, 'meta_title' => 'Keep']);
        $category = Category::factory()->create();
        $product->categories()->attach($category);

        // 第 2 步：图片与描述
        $this->put("/admin/products/{$product->id}/setup/2", ['description' => '<p>Bright</p>', 'short_description' => 'Short', '_sections' => ['seo']])
            ->assertRedirect("/admin/products/{$product->id}/setup/3");
        $product->refresh();
        $this->assertSame('<p>Bright</p>', $product->description);
        $this->assertSame('Keep', $product->meta_title, 'The step decides the sections, not the form.');
        $this->assertSame(1, $product->categories()->count());
        $this->assertSame(3, $product->setup_step);

        // 第 3 步：参数（LED 核心参数 + 模板参数）
        $control = $this->cabinet->fields()->where('label', 'Control system')->sole();
        $this->put("/admin/products/{$product->id}/setup/3", ['spec' => ['pixel_pitch' => '3.91', 'cabinet_width' => '500', 'cabinet_height' => '500'], 'params' => [$control->id => 'Novastar']])
            ->assertRedirect("/admin/products/{$product->id}/setup/4");
        $this->assertTrue($product->fresh()->spec->isCabinet());

        // 上一步也先保存
        $this->put("/admin/products/{$product->id}/setup/4", ['price' => '120', 'quantity' => 0, 'stock_status' => 'made_to_order', '_go' => 'prev'])
            ->assertRedirect("/admin/products/{$product->id}/setup/3");
        $this->assertSame(12000, $product->fresh()->price);
        $this->assertSame(5, $product->fresh()->setup_step);

        // 跳到到过的步骤可以，没到过的步骤不行
        $this->get("/admin/products/{$product->id}/setup/2")->assertOk()->assertSee('第 2 步，共 6 步');
        $this->get("/admin/products/{$product->id}/setup/6")->assertRedirect("/admin/products/{$product->id}/setup/5");

        $this->put("/admin/products/{$product->id}/setup/5", ['components' => [['name' => 'Receiving card', 'quantity_rule' => 'per_cabinets', 'rule_value' => 1, 'price_mode' => 'included', 'unit' => 'pcs']]])
            ->assertRedirect("/admin/products/{$product->id}/setup/6");
        $this->assertSame(1, $product->quoteComponents()->count());

        $this->get("/admin/products/{$product->id}/setup/6")->assertOk()->assertSee('上架前检查')
            ->assertViewHas('checklist', fn (array $list) => collect($list)->firstWhere('label', '点间距和箱体尺寸')['done'] === true
                && collect($list)->firstWhere('label', '至少一张商品图片')['done'] === false);

        $this->put("/admin/products/{$product->id}/setup/6", ['meta_description' => 'SEO text', 'publish' => '1', 'is_featured' => '1'])
            ->assertRedirect("/admin/products/{$product->id}/edit")->assertSessionHas('success', '商品已上架，可以在前台查看。');

        $product->refresh();
        $this->assertTrue($product->is_active);
        $this->assertTrue($product->is_featured);
        $this->assertNull($product->setup_step);
        $this->assertSame('SEO text', $product->meta_description);
        $this->assertSame('Novastar', $product->specValues()->value('value'));
    }

    public function test_templates_without_quote_components_skip_step_five(): void
    {
        $product = Product::factory()->create(['spec_template_id' => $this->accessory->id, 'setup_step' => 4, 'is_active' => false]);

        $this->get("/admin/products/{$product->id}/setup/4")->assertOk()->assertSee('第 4 步，共 5 步')->assertDontSee('name="spec[pixel_pitch]"', false);
        $this->put("/admin/products/{$product->id}/setup/4", ['price' => '9', 'quantity' => 3])->assertRedirect("/admin/products/{$product->id}/setup/6");
        $this->assertSame(6, $product->fresh()->setup_step);
        $this->get("/admin/products/{$product->id}/setup/5")->assertRedirect("/admin/products/{$product->id}/setup/6");
    }

    public function test_publishing_needs_a_price_and_can_be_skipped(): void
    {
        $product = Product::factory()->create(['spec_template_id' => $this->accessory->id, 'setup_step' => 6, 'is_active' => false, 'price' => 0]);

        $this->put("/admin/products/{$product->id}/setup/6", ['publish' => '1'])->assertSessionHasErrors('is_active');
        $this->assertFalse($product->fresh()->is_active);

        $this->put("/admin/products/{$product->id}/setup/6", ['publish' => '0'])
            ->assertRedirect("/admin/products/{$product->id}/edit")
            ->assertSessionHas('success', '商品已保存，暂不上架。需要时在编辑页打开「在店铺前台显示」。');
        $this->assertNull($product->fresh()->setup_step);
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_changing_the_template_in_step_one_clears_unused_data(): void
    {
        $product = Product::factory()->create(['name' => 'Module', 'spec_template_id' => $this->cabinet->id, 'setup_step' => 4, 'is_active' => false]);
        ProductSpec::factory()->for($product)->create();

        $this->get("/admin/products/{$product->id}/setup/1")->assertOk()
            ->assertViewHas('templates', fn (array $t) => collect($t)->firstWhere('id', $this->accessory->id)['clears'] === ['LED 核心参数（点间距、箱体尺寸等）']);

        $this->put("/admin/products/{$product->id}/setup/1", ['name' => 'Module', 'sku' => $product->sku, 'spec_template_id' => $this->accessory->id])
            ->assertRedirect("/admin/products/{$product->id}/setup/2");

        $product->refresh();
        $this->assertTrue($product->specTemplate->is($this->accessory));
        $this->assertNull($product->spec);
        $this->assertSame(4, $product->setup_step);
    }

    public function test_unfinished_products_are_marked_and_saving_the_full_page_finishes_them(): void
    {
        $product = Product::factory()->create(['name' => 'Draft cabinet', 'setup_step' => 3, 'is_active' => false]);

        $this->get('/admin/products')->assertOk()->assertSee('未完成 · 第 3 步')->assertSee(route('admin.products.setup', [$product, 3]), false);
        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('新建向导还没完成');
        $this->get("/admin/products/{$product->id}/setup/3")->assertOk();

        $this->put("/admin/products/{$product->id}", ['_sections' => ['basic', 'pricing', 'status'], 'name' => 'Draft cabinet', 'sku' => 'DRAFT-1', 'price' => '10'])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->setup_step);
    }

    public function test_permissions(): void
    {
        $product = Product::factory()->create(['setup_step' => 2]);

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ProductsView])->create(), 'admin');
        $this->get('/admin/products/create')->assertForbidden();
        $this->post('/admin/products/setup', ['name' => 'X', 'spec_template_id' => $this->cabinet->id])->assertForbidden();
        $this->get("/admin/products/{$product->id}/setup/2")->assertForbidden();
        $this->put("/admin/products/{$product->id}/setup/2", ['description' => 'x'])->assertForbidden();

        // 只有新增权限：可以开始向导，但之后的步骤要编辑权限
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ProductsCreate])->create(), 'admin');
        $this->post('/admin/products/setup', ['name' => 'New', 'sku' => 'NEW-1', 'spec_template_id' => $this->cabinet->id])->assertRedirect('/admin/products');
        $this->assertSame(2, Product::query()->where('name', 'New')->value('setup_step'));
        $this->get("/admin/products/{$product->id}/setup/2")->assertForbidden();
    }
}
