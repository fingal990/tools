<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\TaxRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxRateAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_the_list_shows_rates_and_can_be_searched_and_sorted(): void
    {
        TaxRate::factory()->create(['name' => 'VAT', 'country_code' => 'GB', 'state' => null, 'rate' => 20]);
        TaxRate::factory()->create(['name' => 'Sales tax', 'country_code' => 'US', 'state' => 'CA', 'rate' => 8.875]);

        $this->get('/admin/tax-rates')
            ->assertOk()
            ->assertSee('United Kingdom')
            ->assertSee('8.875%')
            ->assertSee('全国统一')
            ->assertSeeInOrder(['United Kingdom', 'United States']);

        $this->get('/admin/tax-rates?q=United+States')->assertSee('Sales tax')->assertDontSee('VAT');
        $this->get('/admin/tax-rates?sort=rate&dir=desc')->assertSeeInOrder(['20%', '8.875%']);
        $this->get('/admin/tax-rates?sort=drop+table&dir=sideways')->assertOk();
    }

    public function test_admins_can_add_edit_and_delete_rates(): void
    {
        $this->get('/admin/tax-rates/create')->assertOk()->assertSee('新增税率');

        $this->post('/admin/tax-rates', ['name' => 'VAT', 'country_code' => 'DE', 'state' => '', 'rate' => '19', 'applies_to_shipping' => '1'])
            ->assertRedirect('/admin/tax-rates')
            ->assertSessionHas('success');

        $rate = TaxRate::query()->sole();
        $this->assertNull($rate->state);
        $this->assertTrue($rate->applies_to_shipping);
        $this->assertSame('19%', $rate->formattedRate());

        $this->get("/admin/tax-rates/{$rate->id}/edit")->assertOk()->assertSee('value="19"', false);

        $this->put("/admin/tax-rates/{$rate->id}", ['name' => 'MwSt', 'country_code' => 'DE', 'rate' => '7', 'applies_to_shipping' => '0'])
            ->assertRedirect('/admin/tax-rates');
        $this->assertSame('MwSt', $rate->fresh()->name);
        $this->assertFalse($rate->fresh()->applies_to_shipping);

        $this->delete("/admin/tax-rates/{$rate->id}")->assertRedirect('/admin/tax-rates');
        $this->assertModelMissing($rate);
    }

    public function test_an_empty_list_points_to_the_first_step_unless_it_is_filtered(): void
    {
        $this->get('/admin/tax-rates')
            ->assertOk()
            ->assertSee('还没有税率')
            ->assertSee('添加第一个税率')
            ->assertDontSee('清除筛选');

        // 排序不算筛选
        $this->get('/admin/tax-rates?sort=rate&dir=desc')->assertSee('添加第一个税率');

        TaxRate::factory()->create(['name' => 'VAT', 'country_code' => 'GB']);

        $this->get('/admin/tax-rates?q=zzz')
            ->assertOk()
            ->assertSee('没有符合条件的记录')
            ->assertSee('清除筛选')
            ->assertSee('href="'.url('/admin/tax-rates').'"', false)
            ->assertDontSee('添加第一个税率');
    }

    public function test_the_first_step_button_needs_the_create_permission(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['tax_rates.view'])->create(), 'admin');

        $this->get('/admin/tax-rates')->assertOk()->assertSee('还没有税率')->assertDontSee('添加第一个税率');
    }

    public function test_the_edit_page_deletes_through_the_delete_form(): void
    {
        $rate = TaxRate::factory()->create(['name' => 'VAT']);

        $html = $this->get("/admin/tax-rates/{$rate->id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<button type="submit" form="delete-tax-rate"[^>]*>/', $html);
        $this->assertMatchesRegularExpression(
            '/<form id="delete-tax-rate" method="POST" action="'.preg_quote(route('admin.tax-rates.destroy', $rate), '/').'"[^>]*x-confirm=/',
            $html,
        );
        $this->assertStringContainsString('name="_method" value="DELETE"', $html);

        $this->delete("/admin/tax-rates/{$rate->id}")->assertRedirect('/admin/tax-rates')->assertSessionHas('success', '税率已删除。');
        $this->assertModelMissing($rate);
    }

    public function test_view_only_admins_get_a_back_link_and_no_save_or_delete(): void
    {
        $rate = TaxRate::factory()->create();
        $this->actingAs(Admin::factory()->withPermissions(['tax_rates.view'])->create(), 'admin');

        $this->get("/admin/tax-rates/{$rate->id}/edit")
            ->assertOk()
            ->assertSee('>返回</a>', false)
            ->assertDontSee('保存修改')
            ->assertDontSee('form="delete-tax-rate"', false)
            ->assertDontSee('id="delete-tax-rate"', false);
    }

    public function test_country_and_state_must_be_unique(): void
    {
        TaxRate::factory()->create(['country_code' => 'GB', 'state' => null]);
        TaxRate::factory()->create(['country_code' => 'US', 'state' => 'CA']);

        $this->post('/admin/tax-rates', ['name' => 'VAT', 'country_code' => 'GB', 'rate' => 20])
            ->assertSessionHasErrors(['country_code' => '该国家/地区与州省组合已存在税率配置。']);

        $this->post('/admin/tax-rates', ['name' => 'Sales tax', 'country_code' => 'US', 'state' => 'CA', 'rate' => 7])
            ->assertSessionHasErrors('country_code');

        $this->post('/admin/tax-rates', ['name' => 'Sales tax', 'country_code' => 'US', 'state' => 'NY', 'rate' => 4])
            ->assertSessionHasNoErrors();
        $this->post('/admin/tax-rates', ['name' => 'Sales tax', 'country_code' => 'US', 'rate' => 0])
            ->assertSessionHasNoErrors();

        // 编辑自己不算重复
        $gb = TaxRate::query()->where('country_code', 'GB')->sole();
        $this->put("/admin/tax-rates/{$gb->id}", ['name' => 'VAT', 'country_code' => 'GB', 'rate' => 5])->assertSessionHasNoErrors();
    }

    public function test_rates_are_validated(): void
    {
        $this->post('/admin/tax-rates', ['name' => '', 'country_code' => 'XX', 'rate' => 150])
            ->assertSessionHasErrors(['name', 'country_code', 'rate']);
    }
}
