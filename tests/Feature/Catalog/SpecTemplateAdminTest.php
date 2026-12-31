<?php

namespace Tests\Feature\Catalog;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use App\Support\Admin\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpecTemplateAdminTest extends TestCase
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
    private function field(array $overrides = []): array
    {
        return ['id' => null, 'group' => '', 'label' => 'Grey scale', 'label_zh' => '', 'type' => 'text', 'unit' => '', 'options' => '', 'placeholder' => '', 'show_in_compare' => '1', 'is_filterable' => '0', ...$overrides];
    }

    public function test_the_presets_are_installed(): void
    {
        $cabinet = SpecTemplate::preset(SpecTemplate::LED_CABINET);
        $accessory = SpecTemplate::preset(SpecTemplate::MODULE_ACCESSORY);
        $other = SpecTemplate::preset(SpecTemplate::OTHER);

        $this->assertTrue($cabinet->uses_led_specs && $cabinet->uses_quote_components);
        $this->assertFalse($accessory->uses_led_specs || $accessory->uses_quote_components);
        $this->assertCount(0, $other->fields);
        $this->assertCount(10, $cabinet->fields);
        $this->assertCount(5, $accessory->fields);

        $control = $cabinet->fields->firstWhere('label', 'Control system');
        $this->assertSame(['Novastar', 'Colorlight', 'Huidu', 'Linsn', 'Other'], $control->optionList());
        $this->assertTrue($control->is_filterable);
        $this->assertSame('100000 hours', $cabinet->fields->firstWhere('label', 'Lifespan')->display('100000'));
        $this->assertSame(['结构', '电气', '控制', '显示', '环境'], array_keys($cabinet->groupedFields()));
    }

    public function test_catalog_editors_create_and_reorder_templates(): void
    {
        $this->get('/admin/spec-templates')->assertOk()->assertSee('LED 箱体')->assertSee('模组及配件');
        $this->get('/admin/spec-templates/create')->assertOk()->assertSee('添加参数');

        $this->post('/admin/spec-templates', [
            'name' => '透明屏',
            'uses_led_specs' => '1',
            'uses_quote_components' => '0',
            'fields' => [
                $this->field(['group' => '显示', 'label' => 'Transparency', 'label_zh' => '通透率', 'type' => 'number', 'unit' => '%', 'is_filterable' => '1']),
                $this->field(['group' => '结构', 'label' => 'Mounting', 'type' => 'select', 'options' => "Hanging\nGlass wall\n\nHanging", 'is_filterable' => '1', 'show_in_compare' => '0']),
            ],
        ])->assertSessionHasNoErrors();

        $template = SpecTemplate::query()->where('name', '透明屏')->sole();
        $this->assertTrue($template->uses_led_specs);
        $this->assertFalse($template->uses_quote_components);
        [$transparency, $mounting] = $template->fields->all();
        $this->assertSame(['Transparency', 'number', '%', false], [$transparency->label, $transparency->type, $transparency->unit, $transparency->is_filterable]);
        $this->assertSame(['Hanging', 'Glass wall'], $mounting->optionList());
        $this->assertTrue($mounting->is_filterable);
        $this->assertFalse($mounting->show_in_compare);

        // 调整顺序：保留 id
        $this->put("/admin/spec-templates/{$template->id}", [
            'name' => '透明屏',
            'uses_led_specs' => '1',
            'fields' => [
                $this->field(['id' => $mounting->id, 'label' => 'Mounting', 'type' => 'select', 'options' => "Hanging\nGlass wall"]),
                $this->field(['id' => $transparency->id, 'label' => 'Transparency', 'type' => 'number', 'unit' => '%']),
            ],
        ])->assertRedirect("/admin/spec-templates/{$template->id}/edit")->assertSessionHas('success', '参数模板已保存。');

        $this->assertSame([$mounting->id, $transparency->id], $template->fresh()->fields->pluck('id')->all());
        $this->get("/admin/spec-templates/{$template->id}/edit")->assertOk()->assertSee('使用情况');
        $this->assertContains('参数模板', collect(app(Navigation::class)->groups(auth('admin')->user()))->pluck('items')->flatten(1)->pluck('label'));
    }

    public function test_fields_are_validated(): void
    {
        $this->post('/admin/spec-templates', ['name' => 'LED 箱体', 'fields' => [$this->field(['type' => 'select', 'options' => "\n"])]])
            ->assertSessionHasErrors(['name', 'fields.0.options' => '下拉选项至少要有一个选项。']);

        $this->post('/admin/spec-templates', ['name' => 'Poster', 'fields' => [$this->field(['label' => 'Size']), $this->field(['label' => 'size']), $this->field(['label' => '', 'type' => 'date'])]])
            ->assertSessionHasErrors(['fields.0.label', 'fields.2.label', 'fields.2.type']);

        $this->assertNull(SpecTemplate::query()->where('name', 'Poster')->first());
    }

    public function test_changing_a_template_in_use_asks_before_clearing_product_data(): void
    {
        $template = SpecTemplate::factory()->cabinet()->create(['name' => 'Rental']);
        $control = SpecTemplateField::factory()->select(['Novastar', 'Huidu'])->for($template, 'template')->create(['label' => 'Control system', 'sort_order' => 0]);
        $voltage = SpecTemplateField::factory()->for($template, 'template')->create(['label' => 'Input voltage', 'sort_order' => 1]);

        $product = Product::factory()->create(['spec_template_id' => $template->id]);
        ProductSpec::factory()->for($product)->create(['extra' => [['label' => 'Connectors', 'value' => 'Aviation plugs']]]);
        $product->quoteComponents()->create(['name' => 'Receiving card', 'quantity_rule' => 'per_cabinets', 'rule_value' => 1, 'price_mode' => 'included', 'unit' => 'pcs']);
        $product->specValues()->create(['spec_template_field_id' => $control->id, 'value' => 'Huidu']);
        $product->specValues()->create(['spec_template_field_id' => $voltage->id, 'value' => '110-220V']);
        $other = Product::factory()->create(['spec_template_id' => $template->id]);
        $other->specValues()->create(['spec_template_field_id' => $control->id, 'value' => 'Novastar']);

        // 关掉两个开关、删掉 Input voltage、删掉 Huidu 选项
        $payload = [
            'name' => 'Rental',
            'uses_led_specs' => '0',
            'uses_quote_components' => '0',
            'fields' => [$this->field(['id' => $control->id, 'label' => 'Control system', 'type' => 'select', 'options' => 'Novastar'])],
        ];

        $this->put("/admin/spec-templates/{$template->id}", $payload)
            ->assertSessionHasErrors(['confirm_clear' => '这次修改会清除商品已填写的数据：1 个商品的 LED 核心参数（点间距、箱体尺寸等）、1 个商品的报价配套清单、2 个已填写的模板参数值。确认没问题后勾选下面的「确认清除」再保存。']);
        $this->assertTrue($template->fresh()->uses_led_specs);
        $this->assertCount(2, $template->fresh()->fields);

        $this->put("/admin/spec-templates/{$template->id}", [...$payload, 'confirm_clear' => '1'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '参数模板已保存，已清除：1 个商品的 LED 核心参数（点间距、箱体尺寸等）、1 个商品的报价配套清单、2 个已填写的模板参数值。');

        $spec = $product->spec()->first();
        $this->assertNull($spec->pixel_pitch);
        $this->assertSame([['label' => 'Connectors', 'value' => 'Aviation plugs']], $spec->extra);
        $this->assertSame(0, $product->quoteComponents()->count());
        $this->assertSame(0, $product->specValues()->count());
        $this->assertSame(['Novastar'], $other->specValues()->pluck('value')->all());
    }

    public function test_the_clear_confirmation_submits_with_the_form_and_the_sidebar_shows_where_the_template_is_used(): void
    {
        $template = SpecTemplate::factory()->cabinet()->create(['name' => 'Rental']);
        $category = Category::factory()->create(['name' => 'Rental screens', 'spec_template_id' => $template->id]);
        ProductSpec::factory()->for(Product::factory()->create(['spec_template_id' => $template->id]))->create();
        $editUrl = "/admin/spec-templates/{$template->id}/edit";

        $this->get($editUrl)->assertOk()
            ->assertSeeInOrder(['>使用情况</h2>', '>1 个商品</span>', 'href="'.route('admin.categories.edit', $category).'"', 'Rental screens'], false);

        // 关掉 LED 核心参数会清除商品数据：先提示，勾选「确认清除」后才保存
        $payload = ['name' => 'Rental', 'uses_led_specs' => '0', 'uses_quote_components' => '1'];
        $this->from($editUrl)->put("/admin/spec-templates/{$template->id}", $payload)->assertRedirect($editUrl);

        $html = $this->get($editUrl)->assertOk()->assertSee('这次修改会清除商品已填写的数据：1 个商品的 LED 核心参数')->getContent();

        // 勾选框在保存表单里面，跟页头和侧栏的「保存修改」一起提交
        $dom = new \DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
        $form = '//form[@action="'.route('admin.spec-templates.update', $template).'"]';
        $this->assertSame(1, (new \DOMXPath($dom))->query($form.'//input[@type="checkbox"][@name="confirm_clear"]')->length);

        $this->put("/admin/spec-templates/{$template->id}", [...$payload, 'confirm_clear' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($template->fresh()->uses_led_specs);
    }

    public function test_deleting_a_template_unlinks_products_and_categories(): void
    {
        $template = SpecTemplate::factory()->create();
        $field = SpecTemplateField::factory()->for($template, 'template')->create();
        $category = Category::factory()->create(['spec_template_id' => $template->id]);
        $product = Product::factory()->create(['spec_template_id' => $template->id]);
        $product->specValues()->create(['spec_template_field_id' => $field->id, 'value' => 'x']);

        $this->delete("/admin/spec-templates/{$template->id}")->assertRedirect('/admin/spec-templates');

        $this->assertNull($category->fresh()->spec_template_id);
        $this->assertNull($product->fresh()->spec_template_id);
        $this->assertSame(0, $product->specValues()->count());
    }

    public function test_categories_choose_a_template_and_children_inherit_it(): void
    {
        $cabinet = SpecTemplate::preset(SpecTemplate::LED_CABINET);
        $parent = Category::factory()->create(['name' => 'Rental']);
        $child = Category::factory()->create(['name' => 'Indoor', 'parent_id' => $parent->id]);

        $this->put("/admin/categories/{$parent->id}", ['name' => 'Rental', 'spec_template_id' => $cabinet->id, 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->put("/admin/categories/{$parent->id}", ['name' => 'Rental', 'spec_template_id' => 999999])->assertSessionHasErrors('spec_template_id');

        $this->assertTrue($child->fresh()->effectiveTemplate()->is($cabinet));
        $this->get("/admin/categories/{$child->id}/edit")->assertOk()->assertSee('沿用上级分类（LED 箱体）');
        $this->get('/admin/categories')->assertViewHas('items', fn (array $items) => $items[0]['template'] === 'LED 箱体' && $items[1]['template'] === null);
        $this->get('/admin/spec-templates')->assertOk()->assertSee('Rental');
    }

    public function test_view_only_and_other_roles(): void
    {
        $template = SpecTemplate::preset(SpecTemplate::LED_CABINET);

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::CategoriesView])->create(), 'admin');
        $this->get("/admin/spec-templates/{$template->id}/edit")->assertOk()->assertSee('只读');
        $this->put("/admin/spec-templates/{$template->id}", ['name' => 'X'])->assertForbidden();
        $this->post('/admin/spec-templates', ['name' => 'X'])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->get('/admin/spec-templates')->assertForbidden();
    }
}
