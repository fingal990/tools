<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Product $product): View
    {
        abort_unless($product->is_active, 404);

        $product->load(['brand', 'variants', 'categories' => fn ($q) => $q->active()]);

        $category = $product->categories->first();

        $related = $category
            ? $category->products()->active()->with('variants')->whereKeyNot($product->id)->inRandomOrder()->limit(4)->get()
            : collect();

        return view('storefront.product', [
            'product' => $product,
            'category' => $category,
            'breadcrumbs' => $category ? $category->ancestors()->push($category) : collect(),
            'description' => Str::sanitizeHtml($product->description ?? ''),
            'related' => $related,
            'jsonLd' => $this->structuredData($product),
        ]);
    }

    /**
     * schema.org Product data for search engine rich results.
     *
     * @return array<string, mixed>
     */
    private function structuredData(Product $product): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'sku' => $product->sku,
            'description' => $product->short_description,
            'image' => $product->imageUrls(),
            'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
            'offers' => array_filter([
                '@type' => 'Offer',
                'url' => route('products.show', $product),
                'priceCurrency' => config('shop.currency'),
                'price' => number_format($product->currentPrice() / 100, 2, '.', ''),
                'priceValidUntil' => $product->saleIsActive() ? $product->sale_ends_at?->toDateString() : null,
                'availability' => $product->inStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            ]),
        ], fn ($value) => $value !== null && $value !== []);
    }
}
