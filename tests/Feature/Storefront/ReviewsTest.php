<?php

namespace Tests\Feature\Storefront;

use App\Enums\AdminRole;
use App\Enums\ReviewStatus;
use App\Filament\Resources\Reviews\Pages\ListReviews;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private function review(Product $product, array $data = []): TestResponse
    {
        return $this->post(route('reviews.store', $product), [
            'rating' => 4,
            'title' => 'Great bag',
            'body' => 'Holds everything and still looks good.',
            ...$data,
        ]);
    }

    public function test_guests_must_sign_in_to_review(): void
    {
        $product = Product::factory()->create();

        $this->review($product)->assertRedirect(route('login'));
        $this->get(route('products.show', $product))->assertSee('to write a review');
    }

    public function test_new_reviews_wait_for_approval(): void
    {
        $product = Product::factory()->create();
        $this->actingAs(User::factory()->create(['name' => 'Jane Mary Doe']));

        $this->review($product)
            ->assertRedirect(route('products.show', $product).'#reviews')
            ->assertSessionHas('review_status');

        $review = ProductReview::query()->sole();
        $this->assertSame(ReviewStatus::Pending, $review->status);
        $this->assertSame('Jane D.', $review->author_name);
        $this->assertFalse($review->is_verified_purchase);

        // Not published yet; only the author's edit form shows it.
        $this->get(route('products.show', $product))
            ->assertSee('No reviews yet.')
            ->assertSee('Your review is waiting for approval.');
    }

    public function test_buyers_get_a_verified_purchase_badge(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $product = Product::factory()->create(['quantity' => 5]);
        $order = $this->placeTestOrder($user, $product, 1);
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        $this->actingAs($user);
        $this->review($product);

        $this->assertTrue(ProductReview::query()->sole()->is_verified_purchase);
    }

    public function test_editing_a_review_sends_it_back_to_moderation(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        ProductReview::factory()->approved()->for($product)->for($user)->create(['rating' => 5]);
        $this->actingAs($user);

        $this->review($product, ['rating' => 2, 'body' => 'Changed my mind after a month.']);

        $review = ProductReview::query()->sole();
        $this->assertSame(2, $review->rating);
        $this->assertSame(ReviewStatus::Pending, $review->status);
        $this->assertSame(0, $product->fresh()->rating_count);
    }

    public function test_reviews_are_validated(): void
    {
        $this->actingAs(User::factory()->create());

        $this->review(Product::factory()->create(), ['rating' => 6, 'body' => 'short'])
            ->assertSessionHasErrorsIn('review', ['rating', 'body']);
    }

    public function test_approved_reviews_update_the_rating_and_show_on_the_store(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['name' => 'Canvas Tote']);
        $product->categories()->attach($category);
        ProductReview::factory()->approved()->for($product)->create(['rating' => 5, 'body' => 'Perfect size for groceries.', 'is_verified_purchase' => true]);
        ProductReview::factory()->approved()->for($product)->create(['rating' => 4]);
        ProductReview::factory()->for($product)->create(['rating' => 1, 'body' => 'Pending complaint text']);
        ProductReview::factory()->for($product)->create(['rating' => 1, 'status' => ReviewStatus::Rejected, 'body' => 'Rejected spam text']);

        $product->refresh();
        $this->assertSame(2, $product->rating_count);
        $this->assertSame(4.5, $product->rating_avg);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('4.5 out of 5, based on 2 reviews')
            ->assertSee('Perfect size for groceries.')
            ->assertSee('Verified purchase')
            ->assertDontSee('Pending complaint text')
            ->assertDontSee('Rejected spam text')
            ->assertSee('"aggregateRating":{"@type":"AggregateRating","ratingValue":4.5,"reviewCount":2}', false);

        $this->get(route('categories.show', $category))->assertSee('Rated 4.5 out of 5');
    }

    public function test_admins_approve_pending_reviews(): void
    {
        $pending = ProductReview::factory()->create(['rating' => 3]);
        $approved = ProductReview::factory()->approved()->create();
        $this->actingAs(Admin::factory()->role(AdminRole::Catalog)->create(), 'admin');

        $this->assertSame('1', ReviewResource::getNavigationBadge());

        Livewire::test(ListReviews::class)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$approved])
            ->callTableAction('approve', $pending);

        $this->assertSame(ReviewStatus::Approved, $pending->fresh()->status);
        $this->assertSame(1, $pending->product->fresh()->rating_count);
    }

    public function test_reviews_can_be_approved_in_bulk(): void
    {
        $reviews = ProductReview::factory()->count(3)->create();
        $this->actingAs(Admin::factory()->create(), 'admin');

        Livewire::test(ListReviews::class)->callTableBulkAction('approve', $reviews);

        $this->assertSame(3, ProductReview::query()->approved()->count());
    }

    public function test_fulfillment_staff_cannot_moderate_reviews(): void
    {
        $this->actingAs(Admin::factory()->role(AdminRole::Fulfillment)->create(), 'admin');

        $this->get(ReviewResource::getUrl('index'))->assertForbidden();
    }
}
