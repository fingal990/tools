<?php

namespace Tests\Feature\Storefront;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    private function addToCart(Product $product, int $quantity = 1, ?ProductVariant $variant = null, ?int $guestCartId = null): TestResponse
    {
        $request = $guestCartId ? $this->withCookie(CartService::COOKIE, (string) $guestCartId) : $this;

        return $request->post('/cart/items', array_filter([
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'quantity' => $quantity,
        ]));
    }

    public function test_guests_can_add_products_and_keep_them_via_a_cookie(): void
    {
        $product = Product::factory()->create(['name' => 'Canvas Tote', 'price' => 2500, 'quantity' => 10]);

        $this->addToCart($product, 2)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Added “Canvas Tote” to your cart.')
            ->assertCookie(CartService::COOKIE);

        $cart = Cart::query()->sole();
        $this->assertNull($cart->user_id);

        $this->withCookie(CartService::COOKIE, (string) $cart->id)
            ->get('/cart')
            ->assertOk()
            ->assertSee('Canvas Tote')
            ->assertSee('$50.00')
            ->assertSeeInOrder(['<span>Cart</span>', '>2</span>'], false);
    }

    public function test_adding_the_same_product_again_increases_the_quantity(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['quantity' => 10]);

        $this->actingAs($user);
        $this->addToCart($product, 2);
        $this->addToCart($product, 3);

        $this->assertSame(5, $user->cart()->sole()->items()->sole()->quantity);
    }

    public function test_quantity_cannot_exceed_stock(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['quantity' => 3]);

        $this->addToCart($product, 4)->assertSessionHasErrors(['quantity' => 'Only 3 left in stock.']);
        $this->assertSame(0, CartItem::query()->count());
    }

    public function test_out_of_stock_and_hidden_products_cannot_be_added(): void
    {
        $this->actingAs(User::factory()->create());

        $this->addToCart(Product::factory()->outOfStock()->create())
            ->assertSessionHasErrors(['quantity' => 'This item is out of stock.']);

        $this->addToCart(Product::factory()->inactive()->create())
            ->assertSessionHasErrors('product_id');

        $this->assertSame(0, CartItem::query()->count());
    }

    public function test_products_with_variants_need_a_valid_option(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['price' => 2000]);
        $variant = ProductVariant::factory()->for($product)->create(['quantity' => 5, 'price' => 2200]);
        $otherVariant = ProductVariant::factory()->create(['quantity' => 5]);

        $this->addToCart($product)->assertSessionHasErrors(['variant_id' => 'Please choose an option.']);
        $this->addToCart($product, 1, $otherVariant)->assertSessionHasErrors('variant_id');

        $this->addToCart($product, 2, $variant)->assertSessionHasNoErrors();

        $item = CartItem::query()->sole();
        $this->assertSame($variant->id, $item->product_variant_id);
        $this->assertSame(4400, $item->lineTotal());
    }

    public function test_variant_stock_is_checked(): void
    {
        $this->actingAs(User::factory()->create());
        $variant = ProductVariant::factory()->create(['quantity' => 1]);

        $this->addToCart($variant->product, 2, $variant)->assertSessionHasErrors(['quantity' => 'Only 1 left in stock.']);
    }

    public function test_cart_lines_can_be_updated_and_removed(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['quantity' => 10, 'price' => 1000]);
        $this->actingAs($user);
        $this->addToCart($product, 1);
        $item = CartItem::query()->sole();

        $this->patch("/cart/items/{$item->id}", ['quantity' => 4])->assertRedirect(route('cart.index'));
        $this->assertSame(4, $item->fresh()->quantity);

        $this->patch("/cart/items/{$item->id}", ['quantity' => 11])->assertSessionHasErrors('quantity');
        $this->patch("/cart/items/{$item->id}", ['quantity' => 0])->assertSessionHasErrors('quantity');
        $this->assertSame(4, $item->fresh()->quantity);

        $this->delete("/cart/items/{$item->id}")->assertRedirect(route('cart.index'));
        $this->assertModelMissing($item);

        $this->get('/cart')->assertSee('Your cart is empty.');
    }

    public function test_shoppers_cannot_change_someone_elses_cart(): void
    {
        $owner = User::factory()->create();
        $product = Product::factory()->create(['quantity' => 10]);
        $this->actingAs($owner);
        $this->addToCart($product, 1);
        $item = CartItem::query()->sole();

        $this->actingAs(User::factory()->create());
        $this->addToCart($product, 1);

        $this->patch("/cart/items/{$item->id}", ['quantity' => 5])->assertNotFound();
        $this->delete("/cart/items/{$item->id}")->assertNotFound();

        $this->assertSame(1, $item->fresh()->quantity);
    }

    public function test_cart_page_warns_about_lines_that_can_no_longer_be_bought(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['quantity' => 5]);
        $this->actingAs($user);
        $this->addToCart($product, 5);

        $product->update(['quantity' => 2]);

        $this->get('/cart')->assertOk()->assertSee('Only 2 left in stock.');

        $product->update(['is_active' => false]);

        $this->get('/cart')->assertOk()->assertSee('This product is no longer available.');
    }

    public function test_guest_cart_is_merged_into_the_account_on_sign_in(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-1']);
        $shared = Product::factory()->create(['quantity' => 4]);
        $guestOnly = Product::factory()->create(['quantity' => 10]);

        // The customer already had 3 of $shared in their account cart.
        $userCart = Cart::query()->create(['user_id' => $user->id]);
        $userCart->items()->create(['product_id' => $shared->id, 'quantity' => 3]);

        $guestCart = Cart::query()->create();
        $guestCart->items()->create(['product_id' => $shared->id, 'quantity' => 2]);
        $guestCart->items()->create(['product_id' => $guestOnly->id, 'quantity' => 1]);

        $this->withCookie(CartService::COOKIE, (string) $guestCart->id)
            ->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])
            ->assertRedirect();

        $this->assertModelMissing($guestCart);
        $items = $userCart->items()->get()->keyBy('product_id');
        $this->assertSame(4, $items[$shared->id]->quantity, 'Merged quantity is capped at the stock.');
        $this->assertSame(1, $items[$guestOnly->id]->quantity);
    }

    public function test_guest_cart_becomes_the_account_cart_when_the_customer_has_none(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-1']);
        $guestCart = Cart::query()->create();
        $guestCart->items()->create(['product_id' => Product::factory()->create()->id, 'quantity' => 1]);

        $this->withCookie(CartService::COOKIE, (string) $guestCart->id)
            ->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1']);

        $this->assertSame($user->id, $guestCart->fresh()->user_id);
    }

    public function test_a_forged_cookie_cannot_claim_a_customers_cart(): void
    {
        $owner = User::factory()->create();
        $cart = Cart::query()->create(['user_id' => $owner->id]);
        $cart->items()->create(['product_id' => Product::factory()->create(['name' => 'Private Item'])->id, 'quantity' => 1]);

        $this->withCookie(CartService::COOKIE, (string) $cart->id)
            ->get('/cart')
            ->assertDontSee('Private Item')
            ->assertSee('Your cart is empty.');
    }

    public function test_old_guest_carts_are_pruned(): void
    {
        $stale = Cart::query()->create();
        $stale->forceFill(['updated_at' => now()->subDays(31)])->saveQuietly();
        $fresh = Cart::query()->create();
        $customerCart = Cart::query()->create(['user_id' => User::factory()->create()->id]);
        $customerCart->forceFill(['updated_at' => now()->subDays(90)])->saveQuietly();

        $this->artisan('model:prune', ['--model' => [Cart::class]])->assertSuccessful();

        $this->assertModelMissing($stale);
        $this->assertModelExists($fresh);
        $this->assertModelExists($customerCart);
    }

    public function test_product_page_has_an_add_to_cart_form(): void
    {
        $product = Product::factory()->create(['quantity' => 3]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee(route('cart.items.store'), false)
            ->assertSee('name="product_id"', false);
    }
}
