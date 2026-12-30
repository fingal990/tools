<?php

namespace Tests\Feature\Catalog;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use App\Services\Catalog\CatalogCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTemplateTest extends TestCase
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

    private function field(SpecTemplate $template, string $label): SpecTemplateField
    {
        return $template->fields()->where('label', $label)->sole();
    }

    /**
     * 完整编辑页提交的基本字段（按区块）。
     *
     * @param  list<string>  $sections
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function form(Product $product, array $sections, array $extra = []): array
    {
        return [
            '_sections' => $sections,
            'name' => $product->name,
            'sku' => $product->sku,
            'price' => '10.00',
            'quantity' => 0,
            'is_active' => '1',
            ...$extra,
        ];
    }

    public function test_the_edit_page_shows_only_what_the_template_needs(): void
    {
        $accessory = Product::factory()->create(['spec_template_id' => $this->accessory->id]);
        $cabinet = Product::factory()->create(['spec_template_id' => $this->cabinet->id]);
        $legacy = Product::factory()->create();
        $voltage = $this->field($this->accessory, 'Input voltage');

        $this->get("/admin/products/{$accessory->id}/edit")->assertOk()
            ->assertDontSee('name="spec[pixel_pitch]"', false)
            ->assertDontSee('id="quote"', false)
            ->assertDontSee('name="_sections[]" value="quote"', false)
            ->assertSee('name="_sections[]" value="specs"', false)
            ->assertSee('name="params['.$voltage->id.']"', false)
            ->assertSee('输入电压 · Input voltage')
            ->assertSee('更换模板');

        $this->get("/admin/products/{$cabinet->id}/edit")->assertOk()
            ->assertSee('name="spec[pixel_pitch]"', false)
            ->assertSee('id="quote"', false)
            ->assertSee('LED 核心参数')
            ->assertSee('点间距和箱体尺寸')
            ->assertSee('控制系统 · Control system');

        $this->get("/admin/products/{$legacy->id}/edit")->assertOk()
            ->assertSee('name="spec[pixel_pitch]"', false)
            ->assertSee('id="quote"', false)
            ->assertSee('还没有选择参数模板');
    }

    public function test_template_parameters_are_validated_and_saved(): void
    {
        $product = Product::factory()->create(['spec_template_id' => $this->cabinet->id]);
        $control = $this->field($this->cabinet, 'Control system');
        $lifespan = $this->field($this->cabinet, 'Lifespan');
        $card = $this->field($this->cabinet, 'Default receiving card');

        $this->put("/admin/products/{$product->id}", $this->form($product, ['basic', 'specs', 'pricing'], [
            'params' => [$control->id => 'Barco', $lifespan->id => 'long'],
        ]))->assertSessionHasErrors(["params.{$control->id}", "params.{$lifespan->id}"]);

        $this->put("/admin/products/{$product->id}", $this->form($product, ['basic', 'specs', 'pricing'], [
            'params' => [$control->id => 'Novastar', $lifespan->id => '100000', $card->id => '  A5s Plus '],
        ]))->assertSessionHasNoErrors();

        $saved = $product->specValues()->pluck('value', 'spec_template_field_id')->all();
        $expected = [$control->id => 'Novastar', $card->id => 'A5s Plus', $lifespan->id => '100000'];
        ksort($saved);
        ksort($expected);
        $this->assertSame($expected, $saved);

        // 清空一个值：删除记录
        $this->put("/admin/products/{$product->id}", $this->form($product, ['basic', 'specs', 'pricing'], [
            'params' => [$control->id => 'Novastar', $lifespan->id => '', $card->id => ''],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['Novastar'], $product->specValues()->pluck('value')->all());

        $this->get("/admin/products/{$product->id}/edit")->assertSee('value="Novastar" selected', false);
    }

    public function test_sections_that_are_not_submitted_stay_unchanged(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['spec_template_id' => $this->accessory->id, 'images' => ['media/a.jpg'], 'meta_title' => 'Keep me']);
        $product->categories()->attach($category);
        $product->variants()->create(['name' => 'Red', 'quantity' => 3, 'sort_order' => 0]);
        $product->priceTiers()->create(['min_quantity' => 10, 'price' => 900, 'sort_order' => 0]);
        // 以前（没有模板时）配置的报价配套：模板不显示这个区块，保存时不能删掉
        $product->quoteComponents()->create(['name' => 'Card', 'quantity_rule' => 'per_cabinets', 'rule_value' => 1, 'price_mode' => 'included', 'unit' => 'pcs']);

        $this->put("/admin/products/{$product->id}", ['_sections' => ['pricing', 'unknown'], 'price' => '12.50'])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(1250, $product->price);
        $this->assertSame(0, $product->priceTiers()->count(), 'Tiers belong to the pricing section.');
        $this->assertSame(['media/a.jpg'], $product->images);
        $this->assertSame('Keep me', $product->meta_title);
        $this->assertSame(1, $product->categories()->count());
        $this->assertSame(1, $product->variants()->count());
        $this->assertSame(1, $product->quoteComponents()->count());
        $this->assertTrue($product->is_active);
    }

    public function test_switching_the_template_clears_what_the_new_one_does_not_use(): void
    {
        $product = Product::factory()->create(['spec_template_id' => $this->cabinet->id]);
        ProductSpec::factory()->for($product)->create(['extra' => [['label' => 'Connectors', 'value' => 'Aviation plugs']], 'note' => 'Keep']);
        $product->quoteComponents()->create(['name' => 'Card', 'quantity_rule' => 'per_cabinets', 'rule_value' => 1, 'price_mode' => 'included', 'unit' => 'pcs']);
        $product->specValues()->create(['spec_template_field_id' => $this->field($this->cabinet, 'Control system')->id, 'value' => 'Huidu']);

        $this->get("/admin/products/{$product->id}/edit")->assertOk()
            ->assertViewHas('templates', fn (array $templates) => collect($templates)->firstWhere('id', $this->accessory->id)['clears']
                === ['LED 核心参数（点间距、箱体尺寸等）', '报价配套清单', '1 个已填写的模板参数值']);

        $this->patch("/admin/products/{$product->id}/template", ['spec_template_id' => $this->accessory->id])
            ->assertRedirect("/admin/products/{$product->id}/edit")
            ->assertSessionHas('success', '已换成「模组及配件」模板，已清除：LED 核心参数（点间距、箱体尺寸等）、报价配套清单、1 个已填写的模板参数值。');

        $product->refresh();
        $this->assertTrue($product->specTemplate->is($this->accessory));
        $this->assertNull($product->spec->pixel_pitch);
        $this->assertSame('Keep', $product->spec->note);
        $this->assertSame(0, $product->quoteComponents()->count());
        $this->assertSame(0, $product->specValues()->count());

        $this->patch("/admin/products/{$product->id}/template", ['spec_template_id' => 999999])->assertSessionHasErrors('spec_template_id');
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->patch("/admin/products/{$product->id}/template", ['spec_template_id' => $this->cabinet->id])->assertForbidden();
    }

    public function test_template_parameters_on_the_storefront_compare_and_quote(): void
    {
        $product = Product::factory()->create(['spec_template_id' => $this->cabinet->id]);
        ProductSpec::factory()->for($product)->create(['extra' => [['label' => 'Connectors', 'value' => 'Aviation plugs']]]);
        $material = $this->field($this->cabinet, 'Cabinet material');
        $lifespan = $this->field($this->cabinet, 'Lifespan');
        $lifespan->update(['show_in_compare' => false]);
        $product->specValues()->create(['spec_template_field_id' => $material->id, 'value' => 'Die-casting aluminium']);
        $product->specValues()->create(['spec_template_field_id' => $lifespan->id, 'value' => '100000.0']);

        $this->get(route('products.show', $product))->assertOk()
            ->assertSeeInOrder(['Pixel pitch', '4.81 mm', 'Cabinet material', 'Die-casting aluminium', 'Lifespan', '100000 hours', 'Connectors', 'Aviation plugs'])
            ->assertSee('"name":"Cabinet material"', false);

        $labels = array_column($product->fresh()->specRows('compare'), 'label');
        $this->assertContains('Cabinet material', $labels);
        $this->assertNotContains('Lifespan', $labels);
        $this->assertContains('Lifespan', array_column($product->fresh()->specRows('pdf'), 'label'));

        $this->post(route('compare.toggle', $product));
        $this->get('/compare')->assertOk()->assertSee('Die-casting aluminium')->assertDontSee('100000 hours');
    }

    public function test_category_pages_filter_by_template_parameters(): void
    {
        $category = Category::factory()->create(['name' => 'Rental']);
        $control = $this->field($this->cabinet, 'Control system');
        $material = $this->field($this->cabinet, 'Cabinet material');
        $make = function (string $name, string $system, string $pitch) use ($category, $control, $material): Product {
            $product = Product::factory()->create(['name' => $name, 'spec_template_id' => $this->cabinet->id]);
            $product->categories()->attach($category);
            ProductSpec::factory()->for($product)->create(['pixel_pitch' => $pitch]);
            $product->specValues()->create(['spec_template_field_id' => $control->id, 'value' => $system]);
            $product->specValues()->create(['spec_template_field_id' => $material->id, 'value' => 'Aluminium']);

            return $product;
        };
        $make('Nova Screen', 'Novastar', '3.91');
        $make('Huidu Screen', 'Huidu', '3.91');
        $make('Nova Fine', 'Novastar', '2.6');

        $url = route('categories.show', $category);
        $this->get($url)->assertOk()
            ->assertViewHas('filterOptions', fn (array $o) => $o['attr'][$control->id]['options'] === ['Novastar' => 'Novastar', 'Huidu' => 'Huidu']
                && $o['attr'][$material->id]['options'] === ['Aluminium' => 'Aluminium'])
            ->assertSee('name="attr['.$control->id.'][]"', false);

        $this->get($url.'?'.http_build_query(['attr' => [$control->id => ['Novastar']]]))
            ->assertSee('Nova Screen')->assertSee('Nova Fine')->assertDontSee('Huidu Screen');

        $this->get($url.'?'.http_build_query(['attr' => [$control->id => ['Novastar']], 'pitch' => ['3.91'], 'sort' => 'name']))
            ->assertSee('Nova Screen')->assertDontSee('Nova Fine')->assertDontSee('Huidu Screen')
            ->assertSee('name="attr['.$control->id.'][]" value="Novastar"', false);

        // 不能筛选的参数、不在选项里的值：忽略
        $this->get($url.'?'.http_build_query(['attr' => [$control->id => ['Barco'], 999999 => ['x']]]))
            ->assertSee('Huidu Screen')->assertViewHas('filters', fn (array $f) => $f['attr'] === []);
    }

    public function test_csv_round_trip_with_template_parameters(): void
    {
        $product = Product::factory()->create(['sku' => 'CAB-1', 'spec_template_id' => $this->cabinet->id]);
        $product->specValues()->create(['spec_template_field_id' => $this->field($this->cabinet, 'Control system')->id, 'value' => 'Huidu']);
        $product->specValues()->create(['spec_template_field_id' => $this->field($this->cabinet, 'Lifespan')->id, 'value' => '80000']);

        $out = fopen('php://memory', 'w+');
        app(CatalogCsv::class)->exportProducts($out);
        rewind($out);
        $header = fgetcsv($out, escape: '');
        $exported = array_combine($header, fgetcsv($out, escape: ''));
        $this->assertSame('LED 箱体', $exported['spec_template']);
        $this->assertSame('Control system:Huidu|Lifespan:80000', $exported['spec_params']);

        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, implode("\n", [
            'sku,name,price,spec_template,pixel_pitch,spec_params',
            'CAB-1,,,,,control system:Novastar|默认接收卡:A5s',
            'ACC-1,Power supply,12,模组及配件,3.91,Input voltage:AC 220V',
            'ACC-2,Cable,5,No such template,,',
            'ACC-3,Cable,5,模组及配件,,Colour:Black',
            'ACC-4,Cable,5,LED 箱体,,Control system:Barco',
            'ACC-5,Cable,5,,,Material:Copper',
        ]));

        $result = app(CatalogCsv::class)->importProducts($path);

        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertCount(4, $result->errors);
        $this->assertStringContainsString('Row 4: Unknown parameter template', $result->errors[0]);
        $this->assertStringContainsString('Row 5: Template “模组及配件” has no parameter “Colour”.', $result->errors[1]);
        $this->assertStringContainsString('Row 6: Parameter “Control system”: “Barco” is not valid. Allowed: Novastar, Colorlight, Huidu, Linsn, Other.', $result->errors[2]);
        $this->assertStringContainsString('Row 7: spec_params needs a parameter template', $result->errors[3]);

        // spec_params 替换全部模板参数（Lifespan 没写，被删除）
        $this->assertSame(['Novastar', 'A5s'], $product->specValues()->orderBy('id')->pluck('value')->all());

        $accessory = Product::query()->where('sku', 'ACC-1')->sole();
        $this->assertTrue($accessory->specTemplate->is($this->accessory));
        $this->assertNull($accessory->spec, 'The accessory template has no LED core parameters, so pixel_pitch is ignored.');
        $this->assertSame(['AC 220V'], $accessory->specValues()->pluck('value')->all());
    }

    public function test_bulk_update_switches_templates(): void
    {
        $products = Product::factory()->count(2)->create(['spec_template_id' => $this->cabinet->id]);
        foreach ($products as $product) {
            ProductSpec::factory()->for($product)->create();
        }

        $this->post('/admin/products/bulk-update', [
            'ids' => $products->pluck('id')->all(),
            'apply' => ['spec_template_id', 'pixel_pitch'],
            'spec_template_id' => $this->accessory->id,
            'pixel_pitch' => '2.5',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', '已批量设置 2 个商品。其中 2 个商品的参数模板不用 LED 核心参数，没有写入 LED 参数。');

        foreach ($products as $product) {
            $this->assertSame($this->accessory->id, $product->fresh()->spec_template_id);
            $this->assertNull($product->spec()->first(), 'Fixed fields cleared and nothing else left on the spec row.');
        }

        $this->post('/admin/products/bulk-update', ['ids' => [$products[0]->id], 'apply' => ['spec_template_id'], 'spec_template_id' => 999999])
            ->assertSessionHasErrorsIn('bulk', 'spec_template_id');
    }
}
