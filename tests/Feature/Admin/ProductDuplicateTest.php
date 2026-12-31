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

class ProductDuplicateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_copy_has_everything_but_unique_values_and_is_inactive(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $cabinet = SpecTemplate::preset(SpecTemplate::LED_CABINET);
        $control = $cabinet->fields()->where('label', 'Control system')->sole();
        $part = Product::factory()->create(['sku' => 'CARD']);
        $category = Category::factory()->create();

        $source = Product::factory()->create([
            'name' => 'P4.81 Cabinet', 'name_zh' => 'P4.81 箱体', 'sku' => 'ISR-P4.81', 'spec_template_id' => $cabinet->id,
            'is_active' => true, 'is_featured' => true, 'rating_avg' => 4.5, 'rating_count' => 3, 'images' => ['media/a.jpg'],
        ]);
        $source->categories()->attach($category);
        ProductSpec::factory()->for($source)->create(['extra' => [['label' => 'Connectors', 'value' => 'Aviation']], 'note' => 'Note']);
        $source->specValues()->create(['spec_template_field_id' => $control->id, 'value' => 'Huidu']);
        $source->priceTiers()->create(['min_quantity' => 10, 'price' => 14900, 'sort_order' => 0]);
        $source->variants()->create(['name' => 'Front service', 'sku' => 'ISR-P4.81-F', 'options' => ['Service' => 'Front'], 'price' => 16000, 'quantity' => 4, 'sort_order' => 0]);
        $source->quoteComponents()->create(['name' => 'Receiving card', 'component_product_id' => $part->id, 'quantity_rule' => 'per_cabinets', 'rule_value' => 1, 'price_mode' => 'charged', 'unit' => 'pcs']);

        $this->post("/admin/products/{$source->id}/duplicate")
            ->assertSessionHas('success', '已复制「P4.81 Cabinet」。新商品未上架，SKU 暂时设为 ISR-P4.81-COPY，请改成正式编号后再上架。');

        $copy = Product::query()->latest('id')->firstOrFail();
        $this->assertNotSame($source->id, $copy->id);
        $this->assertSame(['P4.81 Cabinet (Copy)', 'P4.81 箱体（副本）'], [$copy->name, $copy->name_zh]);
        $this->assertSame('ISR-P4.81-COPY', $copy->sku);
        $this->assertNotSame($source->slug, $copy->slug);
        $this->assertFalse($copy->is_active);
        $this->assertFalse($copy->is_featured);
        $this->assertSame(0, $copy->rating_count);
        $this->assertSame(['media/a.jpg'], $copy->images);
        $this->assertTrue($copy->specTemplate->is($cabinet));
        $this->assertSame([$category->id], $copy->categories->modelKeys());
        $this->assertSame('4.810', $copy->spec->pixel_pitch);
        $this->assertSame([['label' => 'Connectors', 'value' => 'Aviation']], $copy->spec->extra);
        $this->assertSame('Huidu', $copy->specValues()->value('value'));
        $this->assertSame([[10, 14900]], $copy->priceTiers->map(fn ($t) => [$t->min_quantity, $t->price])->all());
        $this->assertSame(['Front service', null, ['Service' => 'Front'], 16000], [$copy->variants[0]->name, $copy->variants[0]->sku, $copy->variants[0]->options, $copy->variants[0]->price]);
        $this->assertSame($part->id, $copy->quoteComponents[0]->component_product_id);

        // 原商品不变
        $source->refresh();
        $this->assertSame(['ISR-P4.81', true], [$source->sku, $source->is_active]);
        $this->assertSame('ISR-P4.81-F', $source->variants()->value('sku'));

        $this->get("/admin/products/{$copy->id}/edit")->assertOk()->assertSee('P4.81 Cabinet (Copy)');
        $this->get('/admin/products')->assertSee(route('admin.products.duplicate', $source), false);
    }

    public function test_the_copy_buttons_ask_first_and_say_what_happens_to_the_skus(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $product = Product::factory()->create(['name' => 'P4.81 Cabinet', 'sku' => 'ISR-P4.81']);
        $plain = Product::factory()->create(['name' => 'Old Lamp', 'sku' => null]);
        $what = '名称加 (Copy)，SKU 设为『原 SKU-COPY』，规格 SKU 清空';

        $studio = $this->get("/admin/products/{$product->id}/edit")->assertOk()->getContent();
        $this->assertStringContainsString("复制出一个未上架的新商品（{$what}），页面上还没保存的修改不会复制。", $this->confirmOf($studio, 'id="duplicate-product"'));

        $list = $this->get('/admin/products')->assertOk()->getContent();
        $this->assertStringContainsString("把「P4.81 Cabinet」复制成一个未上架的新商品（{$what}）。", $this->confirmOf($list, 'action="'.route('admin.products.duplicate', $product).'"'));
        // 原商品没有 SKU 时，副本的 SKU 也是空的
        $this->assertStringContainsString('把「Old Lamp」复制成一个未上架的新商品（名称加 (Copy)，SKU 留空，规格 SKU 清空）。', $this->confirmOf($list, 'action="'.route('admin.products.duplicate', $plain).'"'));
    }

    /**
     * The x-confirm attribute of the form tag that contains $marker.
     */
    private function confirmOf(string $html, string $marker): string
    {
        $this->assertSame(1, preg_match('/<form\b[^>]*'.preg_quote($marker, '/').'[^>]*\sx-confirm="([^"]*)"/', $html, $match), "No confirmed form with {$marker}");

        return $match[1];
    }

    public function test_copying_needs_the_create_permission(): void
    {
        $product = Product::factory()->create();

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ProductsView, AdminPermission::ProductsUpdate])->create(), 'admin');
        $this->post("/admin/products/{$product->id}/duplicate")->assertForbidden();
        $this->get('/admin/products')->assertDontSee(route('admin.products.duplicate', $product), false);
        $this->assertSame(1, Product::query()->count());
    }
}
