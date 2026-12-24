<?php

namespace Tests\Feature;

use App\Models\Admin;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_carry_security_headers(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->get('/admin/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_hsts_is_sent_over_https_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_two_factor_requirement_follows_the_config(): void
    {
        // Filament reads this when it registers the panel routes at boot, so
        // production (ADMIN_REQUIRE_MFA=true) adds the "set up 2FA first" middleware.
        $panel = Filament::getPanel('admin');

        config(['shop.admin_require_mfa' => true]);
        $this->assertTrue($panel->isMultiFactorAuthenticationRequired());

        config(['shop.admin_require_mfa' => false]);
        $this->assertFalse($panel->isMultiFactorAuthenticationRequired());
    }

    public function test_admins_can_open_their_profile_to_set_up_two_factor(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('Authenticator app');
    }

    public function test_two_factor_secrets_are_encrypted_and_hidden(): void
    {
        $admin = Admin::factory()->create();
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        $stored = DB::table('admins')->where('id', $admin->id)->value('app_authentication_secret');

        $this->assertNotSame('JBSWY3DPEHPK3PXP', $stored);
        $this->assertSame('JBSWY3DPEHPK3PXP', $admin->fresh()->getAppAuthenticationSecret());
        $this->assertArrayNotHasKey('app_authentication_secret', $admin->fresh()->toArray());
    }
}
