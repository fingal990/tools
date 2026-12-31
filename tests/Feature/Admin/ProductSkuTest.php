<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\SpecTemplate;
use App\Services\Catalog\CatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SKU 是商品的必填唯一编号：编辑页、新建向导、CSV 都要求，复制时自动生成；商品列表突出显示。
 */
class ProductSkuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['name' => 'P3.91 Cabinet', 'sku' => 'ISR-P3.91', 'price' => '120', 'quantity' => 1, 'is_active' => '1', ...$overrides];
    }

    public function test_the_sku_is_required_trimmed_and_checked(): void
    {
        Product::factory()->create(['sku' => 'TAKEN-1']);

        $this->post('/admin/products', $this->form(['sku' => '']))
            ->assertSessionHasErrors(['sku' => '请填写 SKU 编号（商品的唯一编号，例如 ISR-P3.91-500x500）。']);
        $this->post('/admin/products', $this->form(['sku' => 'P3 91']))
            ->assertSessionHasErrors(['sku' => 'SKU 只能包含英文字母、数字和 - _ . /，不能有空格或中文。']);
        $this->post('/admin/products', $this->form(['sku' => '箱体-1']))->assertSessionHasErrors('sku');
        $this->post('/admin/products', $this->form(['sku' => 'taken-1']))
            ->assertSessionHasErrors(['sku' => 'SKU「taken-1」已被其他商品使用。']);
        $this->post('/admin/products', $this->form(['sku' => str_repeat('A', 65)]))->assertSessionHasErrors('sku');

        $this->post('/admin/products', $this->form(['sku' => '  ISR-P3.91_v2/500.x  ']))->assertSessionHasNoErrors();
        $product = Product::query()->where('name', 'P3.91 Cabinet')->sole();
        $this->assertSame('ISR-P3.91_v2/500.x', $product->sku);

        // 自己的 SKU 不算重复；只差大小写也不算别人的
        $this->put("/admin/products/{$product->id}", $this->form(['sku' => 'isr-p3.91_V2/500.x']))->assertSessionHasNoErrors();
        $this->assertSame('isr-p3.91_V2/500.x', $product->fresh()->sku);

        // 规格 SKU 可以不填，填了也要符合格式
        $this->put("/admin/products/{$product->id}", $this->form(['sku' => 'ISR-1', 'variants' => [
            ['name' => 'Front', 'sku' => '', 'quantity' => 1],
            ['name' => 'Rear', 'sku' => 'REAR 1', 'quantity' => 1],
        ]]))->assertSessionHasErrors(['variants.1.sku' => '规格 SKU 只能包含英文字母、数字和 - _ . /，不能有空格或中文。'])->assertSessionDoesntHaveErrors('variants.0.sku');
    }

    public function test_the_wizard_needs_a_sku_in_step_one_but_not_later(): void
    {
        $template = SpecTemplate::preset(SpecTemplate::OTHER);

        $this->get('/admin/products/create')->assertOk()->assertSee('SKU（商品编号）')->assertSee('必填，每个商品的 SKU 都不能相同');
        $this->post('/admin/products/setup', ['name' => 'Cable', 'spec_template_id' => $template->id])->assertSessionHasErrors('sku');
        $this->assertSame(0, Product::query()->count());

        // 以前没填 SKU 的半成品：后面的步骤照常保存，只有第一步要补
        $draft = Product::factory()->create(['sku' => null, 'spec_template_id' => $template->id, 'setup_step' => 4, 'is_active' => false]);
        $this->put("/admin/products/{$draft->id}/setup/4", ['price' => '9', 'quantity' => 2])->assertSessionHasNoErrors();
        $this->put("/admin/products/{$draft->id}/setup/1", ['name' => 'Cable', 'spec_template_id' => $template->id])->assertSessionHasErrors('sku');
    }

    public function test_products_without_a_sku_are_flagged(): void
    {
        $product = Product::factory()->create(['name' => 'No code yet', 'sku' => null]);
        Product::factory()->create(['name' => 'Has code', 'sku' => 'HAS-1']);

        $this->get("/admin/products/{$product->id}/edit")->assertOk()->assertSee('这个商品还没有 SKU。');
        $this->get('/admin/products')->assertOk()
            ->assertSee('缺少 SKU')
            ->assertViewHas('tabs', fn (array $tabs) => $tabs['missing_sku'] === ['缺少 SKU', 1]);
        $this->get('/admin/products?tab=missing_sku')->assertSee('No code yet')->assertDontSee('Has code');

        $product->update(['sku' => 'NOW-1']);
        $this->get('/admin/products')->assertViewHas('tabs', fn (array $tabs) => ! isset($tabs['missing_sku']));
        $this->get("/admin/products/{$product->id}/edit")->assertDontSee('这个商品还没有 SKU。');
    }

    public function test_the_list_shows_sku_categories_and_template_and_sorts_by_sku(): void
    {
        $template = SpecTemplate::preset(SpecTemplate::LED_CABINET);
        $categories = Category::factory()->count(3)->sequence(['name' => 'Rental'], ['name' => 'Indoor'], ['name' => 'Stage'])->create();
        $b = Product::factory()->create(['name' => 'Bravo', 'sku' => 'BBB-200', 'spec_template_id' => $template->id]);
        $b->categories()->attach($categories->modelKeys());
        Product::factory()->create(['name' => 'Alpha', 'sku' => 'AAA-100']);

        $this->get('/admin/products')->assertOk()
            ->assertSee('sort=sku', false)
            ->assertSee("\$copy('BBB-200', '已复制 SKU')", false)
            // SKU 在商品名称下面一行，分类和参数模板在第三行
            ->assertSeeInOrder(['Bravo', 'BBB-200', 'Indoor', 'Rental', '+1', 'LED 箱体']);

        $this->get('/admin/products?sort=sku&dir=asc')->assertSeeInOrder(['AAA-100', 'BBB-200']);
        $this->get('/admin/products?sort=sku&dir=desc')->assertSeeInOrder(['BBB-200', 'AAA-100']);

        // 搜索 SKU：命中的部分高亮
        $this->get('/admin/products?q=bbb')->assertSee('<mark class="rounded bg-amber-200/80 px-0.5 text-slate-900">BBB</mark>-200', false)->assertDontSee('AAA-100');
    }

    public function test_copies_get_a_free_sku(): void
    {
        $source = Product::factory()->create(['sku' => 'ISR-P4.81']);
        Product::factory()->create(['sku' => 'ISR-P4.81-COPY']);

        $this->post("/admin/products/{$source->id}/duplicate")
            ->assertSessionHas('success', '已复制「'.$source->name.'」。新商品未上架，SKU 暂时设为 ISR-P4.81-COPY-2，请改成正式编号后再上架。');
        $this->assertTrue(Product::query()->where('sku', 'ISR-P4.81-COPY-2')->exists());

        $this->assertSame(str_repeat('L', 59).'-COPY', Product::copySku(str_repeat('L', 64)));

        $plain = Product::factory()->create(['sku' => null]);
        $this->post("/admin/products/{$plain->id}/duplicate")->assertSessionHas('success', '已复制「'.$plain->name.'」。新商品未上架，请填写 SKU 后再上架。');
        $this->assertSame(2, Product::query()->missingSku()->count());
    }

    public function test_csv_rows_with_an_invalid_sku_are_skipped(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "sku,name,price\nGOOD-1,Good,10\nBAD 1,Bad,10\n,Empty,10\n");

        $result = app(CatalogCsv::class)->importProducts($path);

        $this->assertSame(1, $result->created);
        $this->assertSame('Row 3: The SKU may only contain letters, numbers and - _ . / (no spaces).', $result->errors[0]);
        $this->assertStringStartsWith('Row 4:', $result->errors[1]);
    }
}
