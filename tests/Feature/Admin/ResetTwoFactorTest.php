<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function staffWithTwoFactor(RolePreset $role = RolePreset::Fulfillment): Admin
    {
        $staff = Admin::factory()->role($role)->create(['name' => 'Sam Packer']);
        $service = app(TwoFactorAuthentication::class);
        $service->enable($staff, $service->generateSecret());

        return $staff->fresh();
    }

    public function test_owners_can_reset_another_admins_two_factor(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $staff = $this->staffWithTwoFactor();

        $this->get('/admin/admin-accounts')->assertSee('重置两步验证');
        $this->get("/admin/admin-accounts/{$staff->id}/edit")->assertSee(route('admin.admins.reset-two-factor', $staff));

        $this->from('/admin/admin-accounts')->post("/admin/admin-accounts/{$staff->id}/reset-two-factor", ['current_password' => 'password'])
            ->assertRedirect('/admin/admin-accounts')
            ->assertSessionHas('success');

        $staff->refresh();
        $this->assertFalse($staff->hasTwoFactorEnabled());
        $this->assertNull($staff->two_factor_recovery_codes);
    }

    public function test_the_password_is_required(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $staff = $this->staffWithTwoFactor();

        $this->post("/admin/admin-accounts/{$staff->id}/reset-two-factor", ['current_password' => 'wrong', '_account' => $staff->id]);

        // 返回列表时自动打开这个员工的详情弹窗
        $this->get('/admin/admin-accounts')->assertOk()->assertSee('你的密码不正确。')->assertSee('open: true', false);

        $this->assertTrue($staff->fresh()->hasTwoFactorEnabled());
    }

    public function test_admins_cannot_reset_their_own_or_without_permission(): void
    {
        $owner = $this->staffWithTwoFactor(RolePreset::Owner);
        $this->actingAs($owner, 'admin')->withSession([TwoFactorAuthentication::SESSION_PASSED => $owner->id]);

        $this->post("/admin/admin-accounts/{$owner->id}/reset-two-factor", ['current_password' => 'password'])->assertForbidden();

        $staff = $this->staffWithTwoFactor();
        $this->actingAs(Admin::factory()->withPermissions(['admins.view', 'admins.update'])->create(), 'admin');
        $this->post("/admin/admin-accounts/{$staff->id}/reset-two-factor", ['current_password' => 'password'])->assertForbidden();
        $this->get("/admin/admin-accounts/{$staff->id}/edit")->assertDontSee(route('admin.admins.reset-two-factor', $staff));

        // 有重置权限，但对方的角色权限比自己大
        $this->actingAs(Admin::factory()->withPermissions(['admins.view', 'admins.reset_2fa'])->create(), 'admin');
        $this->post("/admin/admin-accounts/{$owner->id}/reset-two-factor", ['current_password' => 'password'])->assertForbidden();

        $this->assertTrue($staff->fresh()->hasTwoFactorEnabled());
        $this->assertTrue($owner->fresh()->hasTwoFactorEnabled());
    }

    public function test_staff_with_the_permission_can_reset_lower_roles(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['admins.view', 'admins.reset_2fa', 'orders.view', 'orders.ship', 'orders.complete'])->create(), 'admin');
        $staff = $this->staffWithTwoFactor();

        $this->post("/admin/admin-accounts/{$staff->id}/reset-two-factor", ['current_password' => 'password'])->assertSessionHas('success');
        $this->assertFalse($staff->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_read_only_viewer_with_the_permission_resets_from_the_edit_page(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['admins.view', 'admins.reset_2fa', 'orders.view', 'orders.ship', 'orders.complete'])->create(), 'admin');
        $staff = $this->staffWithTwoFactor();
        $editUrl = route('admin.admins.edit', $staff);
        $resetForm = 'reset-2fa-form-'.$staff->id;

        $html = $this->get($editUrl)->assertOk()->assertSee('只读')->assertSeeText('登录与安全')->assertDontSee('保存修改')->getContent();

        $dom = new \DOMDocument;
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
        $xpath = new \DOMXPath($dom);
        $mainForm = '//form[@action="'.route('admin.admins.update', $staff).'"]';

        // 密码框和按钮在编辑页的侧栏里，没有被只读的 fieldset 禁用
        $this->assertSame(1, $xpath->query($mainForm.'//button[@type="submit"][@form="'.$resetForm.'"]')->length);
        $this->assertSame(1, $xpath->query($mainForm.'//input[@name="current_password"][@form="'.$resetForm.'"]')->length);
        $this->assertSame(0, $xpath->query('//*[@form="'.$resetForm.'"][ancestor::fieldset[@disabled]]')->length);
        // 重置用的隐藏表单在主表单外面（表单不能嵌套）
        $this->assertSame(1, $xpath->query('//form[@id="'.$resetForm.'"][@action="'.route('admin.admins.reset-two-factor', $staff).'"]')->length);
        $this->assertSame(0, $xpath->query('//form[ancestor::form]')->length);

        $this->from($editUrl)->post(route('admin.admins.reset-two-factor', $staff), ['current_password' => 'password'])
            ->assertRedirect($editUrl)
            ->assertSessionHas('success');
        $this->assertFalse($staff->fresh()->hasTwoFactorEnabled());
    }

    public function test_after_a_reset_the_admin_must_set_up_again_when_required(): void
    {
        config(['shop.admin_require_mfa' => true]);
        $owner = Admin::factory()->create();
        $staff = $this->staffWithTwoFactor();

        $this->actingAs($owner, 'admin')->withSession([TwoFactorAuthentication::SESSION_PASSED => $owner->id]);
        $service = app(TwoFactorAuthentication::class);
        $service->enable($owner, $service->generateSecret());

        $this->post("/admin/admin-accounts/{$staff->id}/reset-two-factor", ['current_password' => 'password'])
            ->assertSessionHas('success', '已重置 Sam Packer 的两步验证，对方下次进入后台时需要重新绑定验证器 App。');

        $this->flushSession();
        $this->actingAs($staff->fresh(), 'admin')->get('/admin')->assertRedirect('/admin/two-factor/setup');
    }
}
