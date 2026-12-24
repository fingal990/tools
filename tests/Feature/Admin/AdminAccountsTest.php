<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAccountsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = Admin::factory()->create();
        $this->actingAs($this->owner, 'admin');
    }

    public function test_owners_can_add_staff_accounts(): void
    {
        Livewire::test(CreateAdmin::class)
            ->fillForm([
                'name' => 'Sam Packer',
                'email' => 'sam@example.com',
                'password' => 'secret-pass-1',
                'role' => AdminRole::Fulfillment->value,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $admin = Admin::query()->where('email', 'sam@example.com')->sole();
        $this->assertSame(AdminRole::Fulfillment, $admin->role);
        $this->assertTrue(Hash::check('secret-pass-1', $admin->password));
    }

    public function test_a_password_is_required_for_new_accounts_only(): void
    {
        Livewire::test(CreateAdmin::class)
            ->fillForm(['name' => 'No Password', 'email' => 'np@example.com', 'role' => AdminRole::Manager->value])
            ->call('create')
            ->assertHasFormErrors(['password' => 'required']);

        $staff = Admin::factory()->role(AdminRole::Manager)->create(['password' => 'old-pass-123']);

        Livewire::test(EditAdmin::class, ['record' => $staff->id])
            ->fillForm(['name' => 'Renamed', 'password' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $staff->refresh();
        $this->assertSame('Renamed', $staff->name);
        $this->assertTrue(Hash::check('old-pass-123', $staff->password));
    }

    public function test_owners_cannot_lock_themselves_out(): void
    {
        Livewire::test(EditAdmin::class, ['record' => $this->owner->id])
            ->assertFormFieldIsDisabled('role')
            ->assertFormFieldIsDisabled('is_active')
            ->assertActionHidden('delete')
            ->fillForm(['role' => AdminRole::Catalog->value, 'is_active' => false])
            ->call('save');

        $this->owner->refresh();
        $this->assertSame(AdminRole::Owner, $this->owner->role);
        $this->assertTrue($this->owner->is_active);
    }

    public function test_deactivated_staff_lose_access(): void
    {
        $staff = Admin::factory()->role(AdminRole::Manager)->create();

        Livewire::test(EditAdmin::class, ['record' => $staff->id])
            ->assertFormFieldIsEnabled('role')
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->actingAs($staff->fresh(), 'admin')->get('/admin')->assertForbidden();
    }
}
