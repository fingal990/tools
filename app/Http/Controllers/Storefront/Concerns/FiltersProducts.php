<?php

namespace App\Http\Controllers\Storefront\Concerns;

use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * LED parameter filters for product lists: ?pitch[]=2.6&encapsulation[]=GOB&environment[]=indoor.
 */
trait FiltersProducts
{
    /**
     * Applies the requested filters and returns them, cleaned up.
     *
     * @param  Builder<Product>  $query
     * @return array{pitch: list<string>, encapsulation: list<string>, environment: list<string>}
     */
    protected function applySpecFilters(Builder $query, Request $request): array
    {
        $values = fn (string $key) => array_values(array_unique(array_filter(
            array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) $request->query($key, [])),
            fn (string $v) => $v !== '',
        )));

        $filters = [
            'pitch' => array_values(array_filter($values('pitch'), fn (string $v) => is_numeric($v) && (float) $v > 0 && (float) $v < 1000)),
            'encapsulation' => array_values(array_intersect($values('encapsulation'), ProductSpec::ENCAPSULATIONS)),
            'environment' => array_values(array_intersect($values('environment'), array_keys(ProductSpec::ENVIRONMENTS))),
        ];

        if ($filters['pitch'] !== [] || $filters['encapsulation'] !== [] || $filters['environment'] !== []) {
            $query->whereHas('spec', function (Builder $spec) use ($filters): void {
                if ($filters['pitch'] !== []) {
                    $spec->whereIn('pixel_pitch', array_map(fn ($v) => number_format((float) $v, 3, '.', ''), $filters['pitch']));
                }

                if ($filters['encapsulation'] !== []) {
                    $spec->whereIn('encapsulation', $filters['encapsulation']);
                }

                if ($filters['environment'] !== []) {
                    $spec->whereIn('environment', $filters['environment']);
                }
            });
        }

        return $filters;
    }

    /**
     * Values offered in the filter bar: those of the products in the unfiltered list.
     *
     * @param  Builder<Product>  $query  the list query before filters, sorting and paging
     * @return array{pitch: array<string, string>, encapsulation: array<string, string>, environment: array<string, string>}
     */
    protected function filterOptions(Builder $query): array
    {
        $specs = ProductSpec::query()
            ->whereIn('product_id', (clone $query)->reorder()->select('products.id'))
            ->get(['pixel_pitch', 'encapsulation', 'environment']);

        $pitches = $specs->filter(fn (ProductSpec $s) => $s->pitch() > 0)
            ->sortBy(fn (ProductSpec $s) => $s->pitch())
            ->mapWithKeys(fn (ProductSpec $s) => [$s->pitchLabel() => 'P'.$s->pitchLabel()])
            ->all();

        return [
            'pitch' => $pitches,
            'encapsulation' => collect(ProductSpec::ENCAPSULATIONS)
                ->intersect($specs->pluck('encapsulation')->filter())
                ->mapWithKeys(fn ($v) => [$v => $v])->all(),
            'environment' => collect(ProductSpec::ENVIRONMENTS)
                ->only($specs->pluck('environment')->filter()->unique()->all())
                ->all(),
        ];
    }
}
