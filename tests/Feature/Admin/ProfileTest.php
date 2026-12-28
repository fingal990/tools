<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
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
}
