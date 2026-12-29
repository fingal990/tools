<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function otp(string $secret, int $offsetSteps = 0): string
    {
        $google2fa = new Google2FA;

        return $google2fa->oathTotp($secret, $google2fa->getTimestamp() + $offsetSteps);
    }

    /**
     * @return array{0: Admin, 1: list<string>}
     */
    private function adminWithTwoFactor(): array
    {
        $admin = Admin::factory()->create(['email' => 'staff@example.com']);
        $service = app(TwoFactorAuthentication::class);
        $codes = $service->enable($admin, $service->generateSecret());

        return [$admin->fresh(), $codes];
    }

    public function test_when_required_admins_must_set_up_an_authenticator_first(): void
    {
        config(['shop.admin_require_mfa' => true]);
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin')->assertRedirect('/admin/two-factor/setup');
        $this->getJson('/admin')->assertForbidden();

        $this->get('/admin/two-factor/setup')
            ->assertOk()
            ->assertSee('绑定验证器 App')
            ->assertSee('<svg', false)
            ->assertSee('本店要求所有管理员开启两步验证');
    }

    public function test_when_not_required_admins_without_an_authenticator_can_work(): void
    {
        config(['shop.admin_require_mfa' => false]);

        $this->actingAs(Admin::factory()->create(), 'admin')->get('/admin')->assertOk();
    }

    public function test_setting_up_an_authenticator_shows_recovery_codes_once(): void
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->get('/admin/two-factor/setup')->assertOk();
        $secret = session('admin_two_factor_setup_secret');

        $this->post('/admin/two-factor/setup', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());

        $this->post('/admin/two-factor/setup', ['code' => $this->otp($secret)])
            ->assertRedirect('/admin/two-factor/recovery-codes');

        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactorEnabled());
        $this->assertSame($secret, $admin->two_factor_secret);
        $this->assertCount(8, $admin->two_factor_recovery_codes);

        $this->get('/admin/two-factor/recovery-codes')->assertOk()->assertSee('保存恢复码');
        // 恢复码只显示一次
        $this->get('/admin/two-factor/recovery-codes')->assertRedirect('/admin/profile');

        // 绑定后本次会话直接进入后台
        $this->get('/admin')->assertOk();
    }

    public function test_signing_in_with_two_factor_asks_for_the_code(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $this->get('/admin/orders-somewhere-deep');
        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertRedirect('/admin/two-factor/challenge');

        $this->get('/admin')->assertRedirect('/admin/two-factor/challenge');
        $this->get('/admin/two-factor/challenge')->assertOk()->assertSee('两步验证');

        $this->post('/admin/two-factor/challenge', ['code' => '123456'])->assertSessionHasErrors(['code' => '验证码不正确，请重新输入。']);

        $this->post('/admin/two-factor/challenge', ['code' => $this->otp($admin->two_factor_secret)])
            ->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    public function test_the_same_code_cannot_be_used_twice(): void
    {
        [$admin] = $this->adminWithTwoFactor();
        $code = $this->otp($admin->two_factor_secret);
        $service = app(TwoFactorAuthentication::class);

        $this->assertTrue($service->verify($admin, $admin->two_factor_secret, $code));
        $this->assertFalse($service->verify($admin, $admin->two_factor_secret, $code));
    }

    public function test_recovery_codes_work_once(): void
    {
        [$admin, $codes] = $this->adminWithTwoFactor();
        $this->actingAs($admin, 'admin');

        $this->post('/admin/two-factor/challenge', ['recovery_code' => 'wrong-code1'])->assertSessionHasErrors('recovery_code');

        $this->post('/admin/two-factor/challenge', ['recovery_code' => strtoupper($codes[0])])
            ->assertRedirect('/admin')
            ->assertSessionHas('warning');
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);

        // 新会话里同一个恢复码已经作废
        $this->flushSession();
        $this->actingAs($admin->fresh(), 'admin');
        $this->post('/admin/two-factor/challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->get('/admin')->assertRedirect('/admin/two-factor/challenge');
    }

    public function test_an_unverified_session_cannot_replace_the_authenticator(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $this->actingAs($admin, 'admin')
            ->get('/admin/two-factor/setup')
            ->assertRedirect('/admin/two-factor/challenge');
        $this->post('/admin/two-factor/setup', ['code' => '123456'])->assertRedirect('/admin/two-factor/challenge');
    }

    public function test_secrets_are_encrypted_and_hidden(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $row = DB::table('admins')->where('id', $admin->id)->first();

        $this->assertNotSame($admin->two_factor_secret, $row->two_factor_secret);
        $this->assertStringNotContainsString($admin->two_factor_recovery_codes[0], (string) $row->two_factor_recovery_codes);
        $this->assertArrayNotHasKey('two_factor_secret', $admin->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $admin->toArray());
    }

    public function test_admins_can_turn_two_factor_off_unless_it_is_required(): void
    {
        [$admin] = $this->adminWithTwoFactor();
        $this->actingAs($admin, 'admin')->withSession([TwoFactorAuthentication::SESSION_PASSED => $admin->id]);

        $this->delete('/admin/two-factor', ['current_password' => 'wrong'])->assertSessionHasErrorsIn('twoFactor', 'current_password');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        config(['shop.admin_require_mfa' => true]);
        $this->from('/admin/profile')->delete('/admin/two-factor', ['current_password' => 'password'])->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        config(['shop.admin_require_mfa' => false]);
        $this->from('/admin/profile')->delete('/admin/two-factor', ['current_password' => 'password'])->assertRedirect('/admin/profile');
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_recovery_codes_can_be_regenerated(): void
    {
        [$admin, $codes] = $this->adminWithTwoFactor();
        $this->actingAs($admin, 'admin')->withSession([TwoFactorAuthentication::SESSION_PASSED => $admin->id]);

        $this->post('/admin/two-factor/recovery-codes', ['current_password' => 'password'])
            ->assertRedirect('/admin/two-factor/recovery-codes');

        $this->assertFalse(app(TwoFactorAuthentication::class)->useRecoveryCode($admin->fresh(), $codes[0]));
    }
}
