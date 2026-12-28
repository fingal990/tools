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
