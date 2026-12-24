<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WishlistTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_can_save_and_remove_products(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Rain Jacket']);
        $this->actingAs($user);

        $this->from(route('products.show', $product))
            ->post(route('wishlist.toggle', $product))
            ->assertRedirect(route('products.show', $product))
            ->assertSessionHas('status', 'Saved “Rain Jacket” to your wishlist.');

        $this->get(route('products.show', $product))->assertSee('♥ Saved to your wishlist');
        $this->get('/account/wishlist')->assertOk()->assertSee('Rain Jacket');

        $this->post(route('wishlist.toggle', $product))->assertSessionHas('status', 'Removed “Rain Jacket” from your wishlist.');
        $this->assertSame(0, $user->wishlist()->count());
    }

    public function test_hidden_products_stay_listed_as_unavailable(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->inactive()->create(['name' => 'Old Jacket']);
        $user->wishlist()->attach($product);

        $this->actingAs($user)->get('/account/wishlist')->assertSee('Old Jacket')->assertSee('No longer available.');
    }

    public function test_guests_sign_in_and_return_to_the_product(): void
    {
        $product = Product::factory()->create();

        $this->post(route('wishlist.toggle', $product))->assertRedirect(route('login'));

        $this->get(route('wishlist.sign-in', $product))->assertRedirect(route('login'));
        $this->assertSame(route('products.show', $product), session('url.intended'));
    }

    public function test_wishlists_are_private(): void
    {
        $other = User::factory()->create();
        $other->wishlist()->attach(Product::factory()->create(['name' => 'Their Secret Gift']));

        $this->actingAs(User::factory()->create())->get('/account/wishlist')->assertDontSee('Their Secret Gift');
    }

    public function test_recently_viewed_products_follow_the_shopper(): void
    {
        $first = Product::factory()->create(['name' => 'First Product']);
        $second = Product::factory()->create(['name' => 'Second Product']);
        $hidden = Product::factory()->create(['name' => 'Later Hidden']);

        $this->get(route('products.show', $first));
        $this->get(route('products.show', $hidden));
        $hidden->update(['is_active' => false]);
        $this->get(route('products.show', $second))->assertSee('Recently viewed')->assertSee('First Product');

        $this->get('/')
            ->assertSee('Recently viewed')
            ->assertSeeInOrder(['Recently viewed', 'Second Product', 'First Product'])
            ->assertDontSee('Later Hidden');
    }

    public function test_a_product_page_does_not_list_itself_as_recently_viewed(): void
    {
        $product = Product::factory()->create();

        $this->get(route('products.show', $product));
        $this->get(route('products.show', $product))->assertDontSee('Recently viewed');
    }
}
