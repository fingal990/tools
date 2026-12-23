<?php

namespace Tests\Feature\Account;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function validAddress(array $overrides = []): array
    {
        return [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'line1' => '1 Market St',
            'city' => 'San Francisco',
            'state' => 'CA',
            'postal_code' => '94105',
            'country_code' => 'US',
            'phone' => '+1 415 555 0100',
            ...$overrides,
        ];
    }

    public function test_the_first_address_becomes_the_default(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/account/addresses', $this->validAddress())
            ->assertRedirect(route('account.addresses.index'));

        $address = $user->addresses()->sole();
        $this->assertTrue($address->is_default);

        $this->get('/account/addresses')->assertOk()->assertSee('1 Market St')->assertSee('United States');
    }

    public function test_a_new_default_replaces_the_old_one(): void
    {
        $user = User::factory()->create();
        $old = Address::factory()->for($user)->create(['is_default' => true]);

        $this->actingAs($user)
            ->post('/account/addresses', $this->validAddress(['line1' => '9 Pier Rd', 'is_default' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($old->fresh()->is_default);
        $this->assertTrue($user->addresses()->where('line1', '9 Pier Rd')->sole()->is_default);
    }

    public function test_state_is_required_for_us_addresses_but_not_elsewhere(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/account/addresses', $this->validAddress(['state' => '']))
            ->assertSessionHasErrors('state');

        $this->post('/account/addresses', $this->validAddress(['state' => '', 'country_code' => 'GB', 'city' => 'London']))
            ->assertSessionHasNoErrors();
    }

    public function test_unknown_countries_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/account/addresses', $this->validAddress(['country_code' => 'XX']))
            ->assertSessionHasErrors('country_code');
    }

    public function test_customers_can_edit_their_address(): void
    {
        $user = User::factory()->create();
        $address = Address::factory()->for($user)->create();

        $this->actingAs($user)->get("/account/addresses/{$address->id}/edit")->assertOk();

        $this->put("/account/addresses/{$address->id}", $this->validAddress(['city' => 'Oakland']))
            ->assertRedirect(route('account.addresses.index'));

        $this->assertSame('Oakland', $address->fresh()->city);
    }

    public function test_customers_cannot_touch_someone_elses_address(): void
    {
        $address = Address::factory()->create();

        $this->actingAs(User::factory()->create());

        $this->get("/account/addresses/{$address->id}/edit")->assertNotFound();
        $this->put("/account/addresses/{$address->id}", $this->validAddress())->assertNotFound();
        $this->post("/account/addresses/{$address->id}/default")->assertNotFound();
        $this->delete("/account/addresses/{$address->id}")->assertNotFound();

        $this->assertModelExists($address);
    }

    public function test_deleting_the_default_promotes_another_address(): void
    {
        $user = User::factory()->create();
        $default = Address::factory()->for($user)->create(['is_default' => true]);
        $other = Address::factory()->for($user)->create();

        $this->actingAs($user)->delete("/account/addresses/{$default->id}");

        $this->assertModelMissing($default);
        $this->assertTrue($other->fresh()->is_default);
    }

    public function test_make_default(): void
    {
        $user = User::factory()->create();
        $first = Address::factory()->for($user)->create(['is_default' => true]);
        $second = Address::factory()->for($user)->create();

        $this->actingAs($user)->post("/account/addresses/{$second->id}/default");

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);
    }
}
