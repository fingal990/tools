<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * 「上次登录」只在完整登录成功（密码 + 需要时的两步验证）后记录。
 */
class LastLoginTest extends TestCase
{
    use RefreshDatabase;

    private const AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0';

    private function otp(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    public function test_a_password_login_is_recorded(): void
    {
        config(['shop.admin_require_mfa' => false]);
        $admin = Admin::factory()->create(['email' => 'staff@example.com']);

        $this->withHeader('User-Agent', self::AGENT)->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertRedirect('/admin');

        $admin->refresh();
        $this->assertTrue($admin->last_login_at->isToday());
        $this->assertSame('198.51.100.7', $admin->last_login_ip);
        $this->assertSame('Edge · Windows', $admin->lastLoginDevice());
    }

    public function test_failed_logins_are_not_recorded(): void
    {
        $admin = Admin::factory()->create(['email' => 'staff@example.com']);

        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'wrong'])->assertSessionHasErrors();

        $this->assertNull($admin->fresh()->last_login_at);
    }

    public function test_two_factor_logins_are_recorded_after_the_code(): void
    {
        $admin = Admin::factory()->create(['email' => 'staff@example.com']);
        $service = app(TwoFactorAuthentication::class);
        $service->enable($admin, $service->generateSecret());

        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertRedirect('/admin/two-factor/challenge');
        $this->assertNull($admin->fresh()->last_login_at);

        $this->post('/admin/two-factor/challenge', ['code' => $this->otp($admin->fresh()->two_factor_secret)])->assertRedirect('/admin');
        $this->assertNotNull($admin->fresh()->last_login_at);
    }

    public function test_required_setup_completes_the_login(): void
    {
        config(['shop.admin_require_mfa' => true]);
        $admin = Admin::factory()->create(['email' => 'staff@example.com']);

        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])->assertRedirect('/admin/two-factor/setup');
        $this->assertNull($admin->fresh()->last_login_at);

        $this->get('/admin/two-factor/setup')->assertOk();
        $this->post('/admin/two-factor/setup', ['code' => $this->otp(session('admin_two_factor_setup_secret'))])
            ->assertRedirect('/admin/two-factor/recovery-codes');

        $this->assertNotNull($admin->fresh()->last_login_at);
    }

    public function test_binding_from_the_profile_is_not_a_login(): void
    {
        config(['shop.admin_require_mfa' => false]);
        $admin = Admin::factory()->create(['last_login_at' => now()->subDays(3)]);
        $this->actingAs($admin, 'admin');

        $this->get('/admin/two-factor/setup')->assertOk();
        $this->post('/admin/two-factor/setup', ['code' => $this->otp(session('admin_two_factor_setup_secret'))]);

        $this->assertTrue($admin->fresh()->last_login_at->lt(now()->subDays(2)));
    }

    public function test_the_last_login_is_shown(): void
    {
        $admin = Admin::factory()->create([
            'last_login_at' => now()->subHour(), 'last_login_ip' => '198.51.100.7', 'last_login_user_agent' => self::AGENT,
        ]);
        $this->actingAs($admin, 'admin');

        $this->get('/admin/profile')->assertOk()->assertSee('上次登录')->assertSee('198.51.100.7')->assertSee('Edge · Windows');
        $this->get('/admin/admin-accounts')->assertOk()->assertSee('198.51.100.7');
    }
}
