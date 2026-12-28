<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
