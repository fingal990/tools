<?php

namespace Tests\Feature\Promotions;

use App\Enums\AdminRole;
use App\Enums\CouponType;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Filament\Resources\Coupons\Pages\EditCoupon;
use App\Models\Admin;
use App\Models\Coupon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CouponAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_create_percent_and_fixed_coupons(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Manager)->create(), 'admin');

        $this->get(CouponResource::getUrl('index'))->assertOk();

        Livewire::test(CreateCoupon::class)
            ->fillForm(['name' => '15% off', 'code' => 'spring15', 'type' => CouponType::Percent->value, 'percent_value' => 15, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateCoupon::class)
            ->fillForm(['name' => '$10 off $80', 'is_automatic' => true, 'type' => CouponType::Fixed->value, 'fixed_value' => '10.00', 'min_subtotal' => '80', 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $percent = Coupon::query()->where('code', 'SPRING15')->sole();
        $this->assertSame(15, $percent->value);

        $fixed = Coupon::query()->where('name', '$10 off $80')->sole();
        $this->assertNull($fixed->code);
        $this->assertSame(1000, $fixed->value);
        $this->assertSame(8000, $fixed->min_subtotal);

        Livewire::test(EditCoupon::class, ['record' => $fixed->id])
            ->assertFormSet(['fixed_value' => 10, 'min_subtotal' => 80]);
    }

    public function test_codes_are_required_unless_automatic(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        Livewire::test(CreateCoupon::class)
            ->fillForm(['name' => 'No code', 'type' => CouponType::Percent->value, 'percent_value' => 10])
            ->call('create')
            ->assertHasFormErrors(['code' => 'required']);
    }

    public function test_catalog_editors_cannot_manage_coupons(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');

        $this->get(CouponResource::getUrl('index'))->assertForbidden();
    }
}
