<?php

namespace App\Http\Controllers\Storefront\Concerns;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait SortsProducts
{
    /**
     * Storefront sort options: query-string value => label.
     *
     * @var array<string, string>
     */
    protected array $sortOptions = [
        'newest' => 'Newest',
        'price_asc' => 'Price: Low to High',
        'price_desc' => 'Price: High to Low',
        'name' => 'Name: A to Z',
    ];

    /**
     * @param  Builder<Product>  $query
     */
    protected function applySort(Builder $query, Request $request, string $default = 'newest'): string
    {
        $sort = $request->string('sort')->toString();
        $sort = array_key_exists($sort, $this->sortOptions) ? $sort : $default;

        match ($sort) {
            'price_asc' => $query->orderBy('price')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price')->orderBy('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->latest('id'),
        };

        return $sort;
    }
}
