<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_pages_render(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Jane Doe']));

        $this->get('/account')->assertOk()->assertSee('Jane Doe');
        $this->get('/account/profile')->assertOk();
    }

    public function test_name_can_be_changed_without_losing_verification(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/account/profile', ['name' => 'New Name', 'email' => $user->email])
            ->assertSessionHas('status', 'Profile saved.');

        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_changing_email_requires_verifying_it_again(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put('/account/profile', ['name' => $user->name, 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_password_change_needs_the_current_password(): void
    {
        $user = User::factory()->create(['password' => 'old-pass-123']);

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => 'wrong',
                'password' => 'new-pass-123',
                'password_confirmation' => 'new-pass-123',
            ])
            ->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => 'old-pass-123',
                'password' => 'new-pass-123',
                'password_confirmation' => 'new-pass-123',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-pass-123', $user->fresh()->password));
    }
}
