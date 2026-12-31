<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(): Admin
    {
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin');

        return $owner;
    }

    public function test_the_role_list_shows_cards_with_staff_counts(): void
    {
        $this->actingAsOwner();
        Admin::factory()->count(2)->role(RolePreset::Fulfillment)->create();

        $this->get('/admin/roles')
            ->assertOk()
            ->assertSee('员工与权限')
            ->assertSee('角色与权限')
            ->assertSee(RolePreset::Owner->label())
            ->assertSee('全部权限（不可修改）')
            ->assertSee(RolePreset::Fulfillment->label())
            ->assertSee('2 个账号')
            ->assertSee('可配置');
    }

    public function test_owners_can_create_roles(): void
    {
        $this->actingAsOwner();

        $this->get('/admin/roles/create')->assertOk()->assertSee('新建角色')->assertSee('从已有角色复制');

        $this->post('/admin/roles', [
            'name' => '客服专员',
            'description' => '处理顾客问题',
            'color' => 'success',
            'permissions' => ['customers.password_reset', 'orders.view'],
        ])->assertRedirect('/admin/roles')->assertSessionHasNoErrors();

        $role = Role::query()->where('name', '客服专员')->sole();
        $this->assertFalse($role->is_system);
        $this->assertSame('success', $role->color);
        // 自动补上「顾客 · 查看」，按目录顺序保存
        $this->assertSame(['orders.view', 'customers.view', 'customers.password_reset'], $role->permissions);
    }

    public function test_owners_can_update_and_delete_roles(): void
    {
        $this->actingAsOwner();
        $role = Role::factory()->permissions(['orders.view'])->create(['name' => '临时角色']);

        $this->get("/admin/roles/{$role->id}/edit")->assertOk()->assertSee('编辑角色：临时角色');

        $this->put("/admin/roles/{$role->id}", [
            'name' => '临时角色 2',
            'color' => 'info',
            'permissions' => ['products.update'],
        ])->assertRedirect("/admin/roles/{$role->id}/edit")->assertSessionHasNoErrors();

        $role->refresh();
        $this->assertSame('临时角色 2', $role->name);
        $this->assertSame(['products.view', 'products.update'], $role->permissions);

        $this->delete("/admin/roles/{$role->id}")->assertRedirect('/admin/roles');
        $this->assertModelMissing($role);
    }

    public function test_the_edit_page_counts_the_accounts_using_the_role(): void
    {
        $this->actingAsOwner();
        $role = Role::factory()->permissions(['orders.view'])->create();
        Admin::factory()->count(3)->create(['role_id' => $role->id, 'name' => 'Role Member']);
        Admin::factory()->create(['name' => 'Someone Else']);
        $adminsUrl = route('admin.admins.index', ['role' => $role->id]);

        $this->get("/admin/roles/{$role->id}/edit")->assertOk()
            ->assertSeeText('使用这个角色的账号')
            ->assertSeeText('有 3 个员工账号使用这个角色。')
            ->assertSee('href="'.$adminsUrl.'"', false);

        // 链接打开的员工列表只有这个角色的账号
        $this->get($adminsUrl)->assertOk()->assertSee('Role Member')->assertDontSee('Someone Else');

        // 看不了员工列表的管理员只看到数量
        $this->actingAs(Admin::factory()->withPermissions(['roles.view', 'roles.update'])->create(), 'admin');
        $this->get("/admin/roles/{$role->id}/edit")->assertOk()
            ->assertSeeText('有 3 个员工账号使用这个角色。')
            ->assertDontSee($adminsUrl, false);
    }

    public function test_roles_can_be_copied(): void
    {
        $this->actingAsOwner();
        $source = RolePreset::Catalog->role();

        $this->get("/admin/roles/create?from={$source->id}")
            ->assertOk()
            ->assertSee('已复制「'.$source->name.'」的权限')
            ->assertSee($source->name.' 副本');
    }

    public function test_the_owner_role_cannot_be_changed(): void
    {
        $this->actingAsOwner();
        $owner = RolePreset::Owner->role();

        $this->get("/admin/roles/{$owner->id}/edit")->assertOk()->assertSee('超级管理员是内置角色');
        $this->put("/admin/roles/{$owner->id}", ['name' => 'Hacked', 'color' => 'gray', 'permissions' => ['orders.view']])->assertForbidden();
        $this->delete("/admin/roles/{$owner->id}")->assertForbidden();

        $this->assertSame(RolePreset::Owner->label(), $owner->fresh()->name);
    }

    public function test_roles_in_use_cannot_be_deleted(): void
    {
        $this->actingAsOwner();
        $role = RolePreset::Manager->role();
        Admin::factory()->count(3)->role(RolePreset::Manager)->create();

        $this->from('/admin/roles')->delete("/admin/roles/{$role->id}")
            ->assertRedirect('/admin/roles')
            ->assertSessionHas('error', '有 3 个账号正在使用这个角色，请先给他们换一个角色再删除。');

        $this->assertModelExists($role);
    }

    public function test_names_must_be_unique_and_permissions_valid(): void
    {
        $this->actingAsOwner();

        $this->post('/admin/roles', ['name' => RolePreset::Manager->label(), 'color' => 'gray', 'permissions' => ['orders.view']])
            ->assertSessionHasErrors('name');
        $this->post('/admin/roles', ['name' => '新角色', 'color' => 'gray', 'permissions' => ['orders.fly']])
            ->assertSessionHasErrors('permissions.0');
        $this->post('/admin/roles', ['name' => '新角色', 'color' => 'neon', 'permissions' => ['orders.view']])
            ->assertSessionHasErrors('color');
        $this->post('/admin/roles', ['name' => '新角色', 'color' => 'gray'])
            ->assertSessionHasErrors(['permissions' => '请至少勾选一项权限。']);

        $this->assertDatabaseMissing('admin_roles', ['name' => '新角色']);
    }

    public function test_staff_cannot_grant_permissions_they_do_not_have(): void
    {
        $manager = Admin::factory()->withPermissions([
            'roles.view', 'roles.create', 'roles.update', 'orders.view', 'orders.ship',
        ])->create();
        $this->actingAs($manager, 'admin');

        $this->post('/admin/roles', ['name' => '越权', 'color' => 'gray', 'permissions' => ['orders.ship', 'settings.update']])
            ->assertSessionHasErrors(['permissions' => '不能授予你自己没有的权限：店铺设置 · 查看、店铺设置 · 编辑。']);
        $this->assertDatabaseMissing('admin_roles', ['name' => '越权']);

        $this->post('/admin/roles', ['name' => '发货员', 'color' => 'gray', 'permissions' => ['orders.ship']])->assertSessionHasNoErrors();
        $this->assertSame(['orders.view', 'orders.ship'], Role::query()->where('name', '发货员')->value('permissions'));
    }

    public function test_staff_keep_permissions_they_cannot_grant_when_editing(): void
    {
        $editor = Admin::factory()->withPermissions(['roles.update', 'orders.view', 'orders.ship'])->create();
        $this->actingAs($editor, 'admin');
        $role = Role::factory()->permissions(['orders.view', 'orders.refund', 'settings.view'])->create();

        // 去掉退款（自己没有）不会生效；加上发货（自己有）会生效
        $this->put("/admin/roles/{$role->id}", ['name' => $role->name, 'color' => 'gray', 'permissions' => ['orders.view', 'orders.ship']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['orders.view', 'orders.ship', 'orders.refund', 'settings.view'], $role->fresh()->permissions);

        // 权限表里自己没有的权限是灰色的
        $this->get('/admin/roles/'.$role->id.'/edit')->assertOk()->assertSee('灰色的权限你自己没有');
    }

    public function test_roles_need_their_own_permissions(): void
    {
        $viewer = Admin::factory()->withPermissions(['roles.view'])->create();
        $this->actingAs($viewer, 'admin');
        $role = RolePreset::Manager->role();

        $this->get('/admin/roles')->assertOk()->assertDontSee('新建角色');
        $this->get("/admin/roles/{$role->id}/edit")->assertOk()->assertSee('查看角色：')->assertSee('只读');
        $this->get('/admin/roles/create')->assertForbidden();
        $this->put("/admin/roles/{$role->id}", ['name' => 'x', 'color' => 'gray', 'permissions' => ['orders.view']])->assertForbidden();
        $this->delete("/admin/roles/{$role->id}")->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get('/admin/roles')->assertForbidden();
    }

    public function test_the_menu_shows_roles_only_with_permission(): void
    {
        $this->actingAsOwner();
        $this->get('/admin')->assertSee(route('admin.roles.index'));

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get('/admin')->assertDontSee(route('admin.roles.index'));
    }

    public function test_permission_changes_apply_immediately(): void
    {
        $this->actingAsOwner();
        $role = Role::factory()->permissions(['orders.view'])->create();
        $staff = Admin::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($staff->hasPermission(AdminPermission::ProductsView));

        $this->put("/admin/roles/{$role->id}", ['name' => $role->name, 'color' => 'gray', 'permissions' => ['orders.view', 'products.view']])
            ->assertSessionHasNoErrors();

        $this->assertTrue($staff->fresh()->hasPermission(AdminPermission::ProductsView));
    }
}
