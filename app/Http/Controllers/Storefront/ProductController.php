<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductReview;
use App\Support\Analytics;
use App\Support\RecentlyViewed;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Product $product): View
    {
        abort_unless($product->is_active, 404);

        $product->load(['brand', 'variants', 'spec', 'specTemplate.fields', 'specValues', 'priceTiers', 'quoteComponents', 'categories' => fn ($q) => $q->active()]);

        $category = $product->categories->first();

        $related = $category
            ? $category->products()->active()->with('variants')->whereKeyNot($product->id)->inRandomOrder()->limit(4)->get()
            : collect();

        app(Analytics::class)->viewItem($product);

        $recentlyViewed = app(RecentlyViewed::class);
        $recent = $recentlyViewed->products(4, except: $product);
        $recentlyViewed->add($product);

        $reviews = $product->reviews()->approved()->latest()->paginate(10, pageName: 'reviews');
        $user = request()->user('web');

        return view('storefront.product', [
            'reviews' => $reviews,
            'recent' => $recent,
            'inWishlist' => $user && $user->wishlist()->whereKey($product->id)->exists(),
            'ownReview' => $user ? $product->reviews()->where('user_id', $user->id)->first() : null,
            'product' => $product,
            'category' => $category,
            'breadcrumbs' => $category ? $category->ancestors()->push($category) : collect(),
            'description' => Str::sanitizeHtml((string) ($product->localized('description') ?? '')),
            'related' => $related,
            'jsonLd' => $this->structuredData($product, $reviews->getCollection()),
        ]);
    }

    /**
     * schema.org Product data for search engine rich results.
     *
     * @return array<string, mixed>
     */
    private function structuredData(Product $product, Collection $reviews): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'sku' => $product->sku,
            'description' => $product->short_description,
            'image' => $product->imageUrls(),
            'brand' => $product->shownBrand() ? ['@type' => 'Brand', 'name' => $product->shownBrand()->name] : null,
            'additionalProperty' => collect($product->specRows())->map(fn (array $row) => [
                '@type' => 'PropertyValue',
                'name' => $row['label'],
                'value' => $row['value'],
            ])->all(),
            'aggregateRating' => $product->rating_count > 0 ? [
                '@type' => 'AggregateRating',
                'ratingValue' => round($product->rating_avg, 1),
                'reviewCount' => $product->rating_count,
            ] : null,
            'review' => $reviews->take(5)->map(fn (ProductReview $review) => [
                '@type' => 'Review',
                'author' => ['@type' => 'Person', 'name' => $review->author_name],
                'datePublished' => $review->created_at->toDateString(),
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $review->rating, 'bestRating' => 5],
                'name' => $review->title,
                'reviewBody' => $review->body,
            ])->values()->all(),
            'offers' => array_filter([
                '@type' => 'Offer',
                'url' => route('products.show', $product),
                'priceCurrency' => config('shop.currency'),
                'price' => number_format($product->currentPrice() / 100, 2, '.', ''),
                'priceValidUntil' => $product->saleIsActive() ? $product->sale_ends_at?->toDateString() : null,
                'availability' => match (true) {
                    ! $product->tracksStock() => 'https://schema.org/MadeToOrder',
                    $product->inStock() => 'https://schema.org/InStock',
                    default => 'https://schema.org/OutOfStock',
                },
            ]),
        ], fn ($value) => $value !== null && $value !== []);
    }
}
