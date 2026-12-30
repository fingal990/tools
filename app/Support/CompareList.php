<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

/**
 * Products picked for side-by-side comparison, kept in the session (works for guests too).
 */
class CompareList
{
    public const LIMIT = 4;

    private const SESSION_KEY = 'compare';

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values(array_map('intval', (array) session(self::SESSION_KEY, [])));
    }

    public function count(): int
    {
        return count($this->ids());
    }

    public function has(Product $product): bool
    {
        return in_array($product->id, $this->ids(), true);
    }

    public function isFull(): bool
    {
        return $this->count() >= self::LIMIT;
    }

    /**
     * Adds the product, or removes it when it is already in the list.
     *
     * @return bool|null true added, false removed, null not added because the list is full
     */
    public function toggle(Product $product): ?bool
    {
        if ($this->has($product)) {
            $this->remove($product->id);

            return false;
        }

        if ($this->isFull()) {
            return null;
        }

        session()->put(self::SESSION_KEY, [...$this->ids(), $product->id]);

        return true;
    }

    public function remove(int $id): void
    {
        session()->put(self::SESSION_KEY, array_values(array_diff($this->ids(), [$id])));
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * Products in the order they were added. Products taken off sale drop out of the list.
     *
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        $ids = $this->ids();

        if ($ids === []) {
            return new Collection;
        }

        $products = Product::query()->active()->with(['spec', 'specTemplate.fields', 'specValues', 'priceTiers', 'variants'])->whereKey($ids)->get()->keyBy('id');
        $visible = array_values(array_filter($ids, fn (int $id) => $products->has($id)));

        if ($visible !== $ids) {
            session()->put(self::SESSION_KEY, $visible);
        }

        return new Collection(array_map(fn (int $id) => $products->get($id), $visible));
    }
}
