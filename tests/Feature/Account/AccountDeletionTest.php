<?php

namespace Tests\Feature\Account;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    public function test_the_password_is_required(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-1']);

        $this->actingAs($user)
            ->delete('/account/profile', ['current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('deleteAccount', 'current_password');

        $this->assertModelExists($user);
    }

    public function test_customers_can_delete_their_account_and_orders_are_kept(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-1']);
        $address = Address::factory()->for($user)->create();
        $order = $this->placeTestOrder($user);

        $this->actingAs($user)
            ->delete('/account/profile', ['current_password' => 'secret-pass-1'])
            ->assertRedirect(route('home'));

        $this->assertGuest('web');
        $this->assertModelMissing($user);
        $this->assertModelMissing($address);
        $this->assertNull($order->fresh()->user_id);
        $this->assertSame($user->email, $order->fresh()->email);
    }

    public function test_the_profile_page_offers_account_deletion(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/account/profile')
            ->assertOk()
            ->assertSee('Delete my account');
    }
}
