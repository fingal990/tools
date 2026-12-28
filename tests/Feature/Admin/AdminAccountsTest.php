<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAccountsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = Admin::factory()->create(['name' => 'Olive Owner']);
        $this->actingAs($this->owner, 'admin');
    }

    public function test_owners_can_add_staff_accounts(): void
    {
        $this->get('/admin/admin-accounts')->assertOk()->assertSee('Olive Owner')->assertSee('（你）');
        $this->get('/admin/admin-accounts/create')->assertOk()->assertSee(RolePreset::Fulfillment->description());

        $this->post('/admin/admin-accounts', [
            'name' => 'Sam Packer',
            'email' => 'sam@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
            'role_id' => RolePreset::Fulfillment->role()->id,
            'is_active' => '1',
        ])->assertRedirect('/admin/admin-accounts')->assertSessionHasNoErrors();

        $admin = Admin::query()->where('email', 'sam@example.com')->sole();
        $this->assertSame(RolePreset::Fulfillment->value, $admin->role->key);
        $this->assertTrue(Hash::check('secret-pass-1', $admin->password));
    }

    public function test_a_password_is_required_for_new_accounts_only(): void
    {
        $this->post('/admin/admin-accounts', ['name' => 'No Password', 'email' => 'np@example.com', 'role_id' => RolePreset::Manager->role()->id])
            ->assertSessionHasErrors('password');

        $staff = Admin::factory()->role(RolePreset::Manager)->create(['password' => 'old-pass-123']);

        $this->put("/admin/admin-accounts/{$staff->id}", ['name' => 'Renamed', 'email' => $staff->email, 'password' => '', 'role_id' => RolePreset::Manager->role()->id, 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $staff->refresh();
        $this->assertSame('Renamed', $staff->name);
        $this->assertTrue(Hash::check('old-pass-123', $staff->password));
    }

    public function test_owners_cannot_lock_themselves_out(): void
    {
        $this->get("/admin/admin-accounts/{$this->owner->id}/edit")
            ->assertOk()
            ->assertSee('不能修改自己的角色和启用状态');

        $this->put("/admin/admin-accounts/{$this->owner->id}", ['name' => 'Olive', 'email' => $this->owner->email, 'role_id' => RolePreset::Catalog->role()->id, 'is_active' => '0'])
            ->assertSessionHasNoErrors();

        $this->owner->refresh();
        $this->assertSame(RolePreset::Owner->value, $this->owner->role->key);
        $this->assertTrue($this->owner->is_active);
        $this->assertSame('Olive', $this->owner->name);

        $this->delete("/admin/admin-accounts/{$this->owner->id}")->assertForbidden();
        $this->get('/admin/admin-accounts')->assertDontSee('action="'.route('admin.admins.destroy', $this->owner).'"', false);
    }

    public function test_deactivated_staff_lose_access(): void
    {
        $staff = Admin::factory()->role(RolePreset::Manager)->create();

        $this->put("/admin/admin-accounts/{$staff->id}", ['name' => $staff->name, 'email' => $staff->email, 'role_id' => RolePreset::Manager->role()->id, 'is_active' => '0'])
            ->assertSessionHasNoErrors();

        $this->actingAs($staff->fresh(), 'admin')->get('/admin')->assertForbidden();
    }

    public function test_staff_accounts_can_be_deleted(): void
    {
        $staff = Admin::factory()->role(RolePreset::Catalog)->create();

        $this->delete("/admin/admin-accounts/{$staff->id}")->assertRedirect('/admin/admin-accounts');
        $this->assertModelMissing($staff);
    }

    public function test_a_new_fulfillment_account_only_sees_order_pages(): void
    {
        $staff = Admin::factory()->role(RolePreset::Fulfillment)->create();

        $this->actingAs($staff, 'admin')->get('/admin')
            ->assertSee('订单管理')
            ->assertDontSee('商品管理')
            ->assertDontSee('客户管理')
            ->assertDontSee('管理员账号');
    }

    public function test_managers_cannot_manage_admins(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        $this->get('/admin/admin-accounts')->assertForbidden();
        $this->post('/admin/admin-accounts', [])->assertForbidden();
    }

    public function test_the_list_can_be_filtered(): void
    {
        Admin::factory()->role(RolePreset::Catalog)->create(['name' => 'Cathy Catalog']);
        Admin::factory()->role(RolePreset::Fulfillment)->inactive()->create(['name' => 'Fred Inactive']);
        Admin::factory()->role(RolePreset::Fulfillment)->create([
            'name' => 'Tina Secure', 'two_factor_secret' => 'SECRET', 'two_factor_confirmed_at' => now(),
        ]);

        $this->get('/admin/admin-accounts?role='.RolePreset::Catalog->role()->id)
            ->assertOk()->assertSee('Cathy Catalog')->assertDontSee('Fred Inactive');
        $this->get('/admin/admin-accounts?status=inactive')
            ->assertSee('Fred Inactive')->assertDontSee('Cathy Catalog');
        $this->get('/admin/admin-accounts?mfa=on')
            ->assertSee('Tina Secure')->assertDontSee('Cathy Catalog');
        $this->get('/admin/admin-accounts?mfa=off')
            ->assertSee('Cathy Catalog')->assertDontSee('Tina Secure');
    }

    public function test_the_list_shows_stats_and_details(): void
    {
        Admin::factory()->role(RolePreset::Fulfillment)->create([
            'name' => 'Sam Packer', 'last_login_at' => now()->subHours(3), 'last_login_ip' => '203.0.113.9',
            'last_login_user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15',
        ]);

        $this->get('/admin/admin-accounts')
            ->assertOk()
            ->assertSee('员工总数')
            ->assertSee('已开启两步验证')
            ->assertSee('角色与权限')
            ->assertSee('员工详情')
            ->assertSee('203.0.113.9')
            ->assertSee('Safari · macOS')
            ->assertSee('从未登录')
            ->assertSee('实际权限')
            ->assertSee('发货');
    }

    public function test_owners_can_demote_other_owners(): void
    {
        $other = Admin::factory()->create();

        $this->put("/admin/admin-accounts/{$other->id}", ['name' => $other->name, 'email' => $other->email, 'role_id' => RolePreset::Manager->role()->id, 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($other->fresh()->isOwner());
    }

    /**
     * 正常流程里只有超级管理员能改超级管理员，而操作者自己总是启用的 Owner；
     * 这里绕过策略，确认最后一道保护仍然生效。
     */
    public function test_the_last_active_owner_is_always_kept(): void
    {
        Gate::before(fn () => true);
        $this->actingAs(Admin::factory()->withPermissions(['admins.update', 'admins.delete'])->create(), 'admin');
        $this->owner->refresh();

        $this->put("/admin/admin-accounts/{$this->owner->id}", ['name' => $this->owner->name, 'email' => $this->owner->email, 'role_id' => $this->owner->role_id, 'is_active' => '0'])
            ->assertSessionHasErrors(['role_id' => '至少需要保留一个启用的超级管理员。']);

        $this->from('/admin/admin-accounts')->delete("/admin/admin-accounts/{$this->owner->id}")
            ->assertSessionHas('error', '至少需要保留一个启用的超级管理员。');

        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_staff_can_only_assign_roles_within_their_permissions(): void
    {
        $lead = Admin::factory()->withPermissions(['admins.create', 'admins.update', 'admins.delete', 'orders.ship', 'orders.complete'])->create();
        $this->actingAs($lead, 'admin');
        $account = fn (RolePreset $role, string $email) => [
            'name' => 'New', 'email' => $email, 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'role_id' => $role->role()->id, 'is_active' => '1',
        ];

        $this->get('/admin/admin-accounts/create')->assertOk()->assertSee('只有超级管理员可以分配')->assertSee('权限超出你自己的，不能分配');

        $this->post('/admin/admin-accounts', $account(RolePreset::Fulfillment, 'ok@example.com'))->assertSessionHasNoErrors();
        $this->post('/admin/admin-accounts', $account(RolePreset::Manager, 'mgr@example.com'))
            ->assertSessionHasErrors(['role_id' => '不能分配权限超出你自己的角色。']);
        $this->post('/admin/admin-accounts', $account(RolePreset::Owner, 'own@example.com'))
            ->assertSessionHasErrors(['role_id' => '只有超级管理员可以分配超级管理员角色。']);

        // 不能修改或删除权限比自己大的账号，只能查看
        $this->get("/admin/admin-accounts/{$this->owner->id}/edit")->assertOk()->assertSee('这个账号的角色权限超出你自己的');
        $this->put("/admin/admin-accounts/{$this->owner->id}", ['name' => 'x', 'email' => $this->owner->email, 'role_id' => $this->owner->role_id, 'is_active' => '0'])->assertForbidden();
        $this->delete("/admin/admin-accounts/{$this->owner->id}")->assertForbidden();
        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_view_only_access_to_accounts(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['admins.view'])->create(), 'admin');
        $staff = Admin::factory()->role(RolePreset::Catalog)->create();

        $this->get('/admin/admin-accounts')->assertOk()->assertDontSee('添加员工账号')
            ->assertDontSee('action="'.route('admin.admins.destroy', $staff).'"', false);
        $this->get("/admin/admin-accounts/{$staff->id}/edit")->assertOk()->assertSee('只读');
        $this->get('/admin/admin-accounts/create')->assertForbidden();
        $this->put("/admin/admin-accounts/{$staff->id}", ['name' => 'x', 'email' => $staff->email, 'role_id' => $staff->role_id, 'is_active' => '1'])->assertForbidden();
    }
}
