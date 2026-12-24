<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

/**
 * Products the shopper looked at in this browser session. Kept in the
 * session (no extra cookie), so it needs no consent and ends with the session.
 */
class RecentlyViewed
{
    private const SESSION_KEY = 'recently_viewed';

    private const LIMIT = 8;

    public function add(Product $product): void
    {
        $ids = array_values(array_diff(session(self::SESSION_KEY, []), [$product->id]));
        array_unshift($ids, $product->id);

        session()->put(self::SESSION_KEY, array_slice($ids, 0, self::LIMIT));
    }

    /**
     * Visible products, most recent first.
     *
     * @return Collection<int, Product>
     */
    public function products(int $limit = 4, ?Product $except = null): Collection
    {
        $ids = array_values(array_diff(session(self::SESSION_KEY, []), [$except?->id]));

        if ($ids === []) {
            return new Collection;
        }

        $products = Product::query()->active()->with('variants')->whereKey($ids)->get()->keyBy('id');

        return new Collection(array_slice(array_values(array_filter(
            array_map(fn (int $id) => $products->get($id), $ids),
        )), 0, $limit));
    }
}
