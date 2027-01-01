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

    public function test_the_edit_page_status_follows_the_dates_and_the_usage_limit(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $status = fn (Coupon $coupon) => $this->publishStatus($this->get("/admin/coupons/{$coupon->id}/edit")->assertOk()->getContent());

        $this->assertSame('进行中', $status(Coupon::factory()->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()])));
        $this->assertSame('未开始', $status(Coupon::factory()->create(['starts_at' => now()->addDay()])));
        $this->assertSame('已结束', $status(Coupon::factory()->create(['ends_at' => now()->subMinute()])));
        $this->assertSame('已停用', $status(Coupon::factory()->create(['is_active' => false])));
        // 结算时次数用完的优惠码不能再用
        $this->assertSame('已用完', $status(Coupon::factory()->create(['usage_limit' => 5, 'times_used' => 5])));
        $this->assertSame('新建', $this->publishStatus($this->get('/admin/coupons/create')->assertOk()->getContent()));
    }

    public function test_the_list_and_the_edit_page_show_the_same_status(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $coupons = [
            '进行中' => Coupon::factory()->create(['name' => 'Running', 'usage_limit' => 5, 'times_used' => 4]),
            '已用完' => Coupon::factory()->create(['name' => 'Used up', 'usage_limit' => 5, 'times_used' => 5]),
            '未开始' => Coupon::factory()->create(['name' => 'Later', 'starts_at' => now()->addDay()]),
            '已结束' => Coupon::factory()->create(['name' => 'Over', 'ends_at' => now()->subMinute()]),
            '已停用' => Coupon::factory()->create(['name' => 'Off', 'is_active' => false]),
        ];
        $list = $this->get('/admin/coupons')->assertOk()->getContent();

        foreach ($coupons as $label => $coupon) {
            // 列表里这一行的状态
            $row = substr($list, strpos($list, '>'.$coupon->name.'<'), 1500);
            $this->assertMatchesRegularExpression('/<span[^>]*>\s*'.$label.'\s*<\/span>/u', $row, "{$coupon->name} should be {$label} in the list");
            $this->assertSame($label, $this->publishStatus($this->get("/admin/coupons/{$coupon->id}/edit")->getContent()));
        }
    }

    public function test_the_edit_page_shows_how_often_the_coupon_was_used(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $limited = Coupon::factory()->create(['usage_limit' => 10, 'times_used' => 3]);
        $unlimited = Coupon::factory()->create(['times_used' => 4]);

        $this->get("/admin/coupons/{$limited->id}/edit")->assertOk()->assertSeeText('使用情况')->assertSeeText('已使用 3 次，还可使用 7 次。');
        $this->get("/admin/coupons/{$unlimited->id}/edit")->assertOk()->assertSeeText('已使用 4 次，不限次数。');
        $this->get('/admin/coupons/create')->assertOk()->assertDontSeeText('使用情况');
    }

    public function test_the_automatic_switch_and_the_type_cards_share_the_form_state(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $coupon = Coupon::factory()->automatic()->fixed(1000)->create();

        $html = $this->get("/admin/coupons/{$coupon->id}/edit")->assertOk()->getContent();

        // 侧栏和左边的卡片都在这个表单里，用同一份 Alpine 状态（优惠码框、立减金额框按它显示）
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="'.preg_quote(route('admin.coupons.update', $coupon), '/').'"[^>]*x-data="\{ automatic: true, type: &#039;fixed&#039; \}"/',
            $html,
        );
        $this->assertStringContainsString('x-show="!automatic"', $html);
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

    /**
     * 「发布与排序」卡片标题右边的状态标签。
     */
    private function publishStatus(string $html): ?string
    {
        return preg_match('/>发布与排序<\/h2>\s*<span[^>]*>([^<]+)<\/span>/u', $html, $m) ? $m[1] : null;
    }
}
