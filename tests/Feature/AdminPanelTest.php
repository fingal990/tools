<?php

namespace Tests\Feature;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_the_admin_login_page_renders(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('管理后台登录');
    }

    public function test_active_admins_can_open_the_dashboard(): void
    {
        $this->actingAs(Admin::factory()->create(['name' => 'Ada Admin']), 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertSee('欢迎回来，Ada Admin')
            ->assertSee('仪表盘');
    }

    public function test_inactive_admins_are_denied(): void
    {
        $this->actingAs(Admin::factory()->inactive()->create(), 'admin')
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_storefront_customers_cannot_open_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->get('/admin')
            ->assertRedirect('/admin/login');
    }

    public function test_admins_can_sign_in_and_out(): void
    {
        $admin = Admin::factory()->create(['email' => 'staff@example.com']);

        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->get('/admin/login')->assertRedirect('/admin');

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    public function test_customers_cannot_sign_in_to_the_admin_panel(): void
    {
        User::factory()->create(['email' => 'shopper@example.com']);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'shopper@example.com', 'password' => 'password'])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_inactive_admins_cannot_sign_in(): void
    {
        Admin::factory()->inactive()->create(['email' => 'gone@example.com']);

        $this->post('/admin/login', ['email' => 'gone@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => '该账号已停用，请联系店铺管理员。']);
        $this->assertGuest('admin');
    }

    public function test_repeated_failed_sign_ins_are_locked_out(): void
    {
        Admin::factory()->create(['email' => 'staff@example.com']);

        foreach (range(1, 5) as $attempt) {
            $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => '邮箱或密码不正确。']);
        }

        $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('登录尝试次数过多', session('errors')->first('email'));
        $this->assertGuest('admin');
    }

    public function test_the_sidebar_only_lists_pages_the_admin_may_open(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertSee('工作台')
            ->assertDontSee('管理员账号')
            ->assertDontSee('店铺设置');
    }

    public function test_the_create_command_adds_an_owner(): void
    {
        $this->artisan('admin:create', ['--name' => 'Olivia Owner', '--email' => 'owner@example.com', '--password' => 'secret-pass-1'])
            ->assertSuccessful();

        $admin = Admin::query()->where('email', 'owner@example.com')->sole();
        $this->assertSame(RolePreset::Owner->value, $admin->role->key);
        $this->assertTrue($admin->is_active);

        $this->artisan('admin:create', ['--name' => 'Again', '--email' => 'owner@example.com', '--password' => 'secret-pass-1'])
            ->assertFailed();
    }
}
