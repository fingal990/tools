<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /**
     * Creates or updates the customer's review. Every change goes back to
     * moderation before it is public again.
     */
    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->is_active, 404);

        $validated = $request->validateWithBag('review', [
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        /** @var User $user */
        $user = $request->user('web');

        ProductReview::query()->updateOrCreate(
            ['product_id' => $product->id, 'user_id' => $user->id],
            [
                ...$validated,
                'author_name' => ProductReview::publicName($user->name),
                'status' => ReviewStatus::Pending,
                'is_verified_purchase' => $this->hasBought($user, $product),
            ],
        );

        return redirect(route('products.show', $product).'#reviews')
            ->with('review_status', 'Thank you! Your review will appear once we have checked it.');
    }

    private function hasBought(User $user, Product $product): bool
    {
        return $user->orders()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Completed])
            ->whereHas('items', fn (Builder $items) => $items->where('product_id', $product->id))
            ->exists();
    }
}
