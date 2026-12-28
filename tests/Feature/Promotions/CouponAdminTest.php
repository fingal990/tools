<?php

namespace Tests\Feature\Promotions;

use App\Enums\CouponType;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Coupon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CouponAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_create_percent_and_fixed_coupons(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin/coupons')->assertOk();
        $this->get('/admin/coupons/create')->assertOk()->assertSee('百分比折扣');

        $this->post('/admin/coupons', ['name' => '15% off', 'code' => 'spring15', 'type' => 'percent', 'percent_value' => 15, 'fixed_value' => 'ignored', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->post('/admin/coupons', ['name' => '$10 off $80', 'is_automatic' => '1', 'code' => '', 'type' => 'fixed', 'fixed_value' => '10.00', 'min_subtotal' => '80', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $percent = Coupon::query()->where('code', 'SPRING15')->sole();
        $this->assertSame(15, $percent->value);
        $this->assertSame(CouponType::Percent, $percent->type);

        $fixed = Coupon::query()->where('name', '$10 off $80')->sole();
        $this->assertNull($fixed->code);
        $this->assertTrue($fixed->is_automatic);
        $this->assertSame(1000, $fixed->value);
        $this->assertSame(8000, $fixed->min_subtotal);

        $this->get("/admin/coupons/{$fixed->id}/edit")
            ->assertOk()
            ->assertSee('value="10.00"', false)
            ->assertSee('value="80.00"', false);

        $this->get('/admin/coupons')->assertSee('SPRING15')->assertSee('自动满减')->assertSee('15% off')->assertSee('进行中');
    }

    public function test_free_shipping_coupons_store_zero_and_codes_can_change(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $coupon = Coupon::factory()->create(['code' => 'OLD', 'type' => CouponType::Percent, 'value' => 10]);

        $this->put("/admin/coupons/{$coupon->id}", ['name' => 'Ship free', 'code' => 'shipfree', 'type' => 'free_shipping', 'is_active' => '1', 'ends_at' => now()->addWeek()->format('Y-m-d\TH:i')])
            ->assertRedirect("/admin/coupons/{$coupon->id}/edit")
            ->assertSessionHasNoErrors();

        $coupon->refresh();
        $this->assertSame(CouponType::FreeShipping, $coupon->type);
        $this->assertSame(0, $coupon->value);
        $this->assertSame('SHIPFREE', $coupon->code);
        $this->assertNotNull($coupon->ends_at);
    }

    public function test_codes_are_required_unless_automatic_and_must_be_unique(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        Coupon::factory()->create(['code' => 'TAKEN']);

        $this->post('/admin/coupons', ['name' => 'No code', 'type' => 'percent', 'percent_value' => 10])
            ->assertSessionHasErrors('code');

        $this->post('/admin/coupons', ['name' => 'Dup', 'code' => 'taken', 'type' => 'percent', 'percent_value' => 10])
            ->assertSessionHasErrors('code');

        $this->post('/admin/coupons', ['name' => 'Bad', 'code' => 'X1', 'type' => 'percent', 'percent_value' => 0, 'starts_at' => '2027-02-01T00:00', 'ends_at' => '2027-01-01T00:00'])
            ->assertSessionHasErrors(['percent_value', 'ends_at']);
    }

    public function test_coupons_can_be_deleted(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $coupon = Coupon::factory()->create();

        $this->delete("/admin/coupons/{$coupon->id}")->assertRedirect('/admin/coupons');
        $this->assertModelMissing($coupon);
    }

    public function test_catalog_editors_cannot_manage_coupons(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');

        $this->get('/admin/coupons')->assertForbidden();
        $this->post('/admin/coupons', [])->assertForbidden();
    }
}
