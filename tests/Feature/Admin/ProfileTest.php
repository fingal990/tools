<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_profile_page_shows_the_account_and_two_factor_state(): void
    {
        $this->actingAs(Admin::factory()->create(['name' => 'Pat Staff']), 'admin')
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('Pat Staff')
            ->assertSee('两步验证')
            ->assertSee('开启两步验证');
    }

    public function test_admins_can_update_their_name_and_email(): void
    {
        $admin = Admin::factory()->create();
        Admin::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($admin, 'admin')
            ->put('/admin/profile', ['name' => 'New Name', 'email' => 'taken@example.com'])
            ->assertSessionHasErrors('email');

        $this->put('/admin/profile', ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertSessionHas('success');

        $this->assertSame('new@example.com', $admin->fresh()->email);
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin');

        $this->put('/admin/profile/password', ['current_password' => 'wrong', 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertSessionHasErrors(['current_password' => '当前密码不正确。']);

        $this->put('/admin/profile/password', ['current_password' => 'password', 'password' => 'new-secret-9', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors('password');

        $this->put('/admin/profile/password', ['current_password' => 'password', 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('new-secret-9', $admin->fresh()->password));
    }

    public function test_new_recovery_codes_and_turning_two_factor_off_ask_for_confirmation_and_still_work(): void
    {
        config(['shop.admin_require_mfa' => false]);
        $admin = Admin::factory()->create();
        $twoFactor = app(TwoFactorAuthentication::class);
        $codes = $twoFactor->enable($admin, $twoFactor->generateSecret());
        $this->actingAs($admin->fresh(), 'admin')->withSession([TwoFactorAuthentication::SESSION_PASSED => $admin->id]);

        $html = $this->get('/admin/profile')->assertOk()->getContent();

        // 两个按钮在同一个表单里（共用密码框），点哪个按钮，x-confirm 就问哪件事；关闭两步验证是危险操作
        $regenerateUrl = route('admin.two-factor.recovery-codes.regenerate');
        $this->assertSame(1, preg_match('/<form[^>]*action="'.preg_quote($regenerateUrl, '/').'"[^>]*x-confirm="([^"]*)"/', $html, $form), 'two-factor form with x-confirm');
        $confirm = $form[1];
        $this->assertMatchesRegularExpression("/^disabling\s*\?\s*\{ title: '关闭两步验证',[^}]*danger: true[^}]*\}\s*:\s*\{ title: '重新生成恢复码',/", trim($confirm));
        $this->assertSame(1, preg_match('/<button[^>]*formaction="([^"]+)"[^>]*name="_method" value="DELETE"[^>]*@click="disabling = true"[^>]*>\s*关闭两步验证/', $html, $disable));
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*@click="disabling = false"[^>]*>.*?重新生成恢复码/s', $html);

        $this->post($regenerateUrl, ['current_password' => 'password'])->assertRedirect('/admin/two-factor/recovery-codes');
        $this->assertFalse($twoFactor->useRecoveryCode($admin->fresh(), $codes[0]));

        $this->from('/admin/profile')->post($disable[1], ['_method' => 'DELETE', 'current_password' => 'password'])
            ->assertRedirect('/admin/profile')
            ->assertSessionHas('success');
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());
    }
}
