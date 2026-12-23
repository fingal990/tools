<?php

namespace Tests\Feature;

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
        $this->get('/admin/login')->assertOk();
    }

    public function test_active_admins_can_open_the_dashboard(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get('/admin')
            ->assertOk();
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
}
