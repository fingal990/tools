<?php

namespace App\Http\Controllers\Storefront\Concerns;

use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\ProductSpecValue;
use App\Models\SpecTemplateField;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * LED parameter filters for product lists: ?pitch[]=2.6&encapsulation[]=GOB&environment[]=indoor,
 * plus template parameters marked "filter on category pages" (select type): ?attr[field id][]=Novastar.
 * Values within one parameter are OR-ed, different parameters are AND-ed.
 */
trait FiltersProducts
{
    /**
     * Applies the requested filters and returns them, cleaned up.
     *
     * @param  Builder<Product>  $query
     * @return array{pitch: list<string>, encapsulation: list<string>, environment: list<string>, attr: array<int, list<string>>}
     */
    protected function applySpecFilters(Builder $query, Request $request): array
    {
        $clean = fn (mixed $raw) => array_values(array_unique(array_filter(
            array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) $raw),
            fn (string $v) => $v !== '',
        )));
        $values = fn (string $key) => $clean($request->query($key, []));

        $filters = [
            'pitch' => array_values(array_filter($values('pitch'), fn (string $v) => is_numeric($v) && (float) $v > 0 && (float) $v < 1000)),
            'encapsulation' => array_values(array_intersect($values('encapsulation'), ProductSpec::ENCAPSULATIONS)),
            'environment' => array_values(array_intersect($values('environment'), array_keys(ProductSpec::ENVIRONMENTS))),
            'attr' => $this->attributeFilters($request, $clean),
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

        foreach ($filters['attr'] as $fieldId => $selected) {
            $query->whereHas('specValues', fn (Builder $q) => $q->where('spec_template_field_id', $fieldId)->whereIn('value', $selected));
        }

        return $filters;
    }

    /**
     * ?attr[id][]=value for filterable select parameters; unknown parameters and values are dropped.
     *
     * @param  callable(mixed): list<string>  $clean
     * @return array<int, list<string>>
     */
    private function attributeFilters(Request $request, callable $clean): array
    {
        $raw = $request->query('attr', []);

        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $ids = array_values(array_filter(array_map(fn ($id) => is_numeric($id) ? (int) $id : 0, array_keys($raw))));
        $fields = SpecTemplateField::query()->whereKey($ids)->where('type', 'select')->where('is_filterable', true)->get()->keyBy('id');
        $filters = [];

        foreach ($raw as $id => $selected) {
            $field = $fields->get((int) $id);
            $selected = $field ? array_values(array_intersect($clean($selected), $field->optionList())) : [];

            if ($selected !== []) {
                $filters[(int) $id] = $selected;
            }
        }

        ksort($filters);

        return $filters;
    }

    /**
     * Values offered in the filter bar: those of the products in the unfiltered list.
     *
     * @param  Builder<Product>  $query  the list query before filters, sorting and paging
     * @return array{pitch: array<string, string>, encapsulation: array<string, string>, environment: array<string, string>, attr: array<int, array{label: string, options: array<string, string>}>}
     */
    protected function filterOptions(Builder $query): array
    {
        $ids = (clone $query)->reorder()->select('products.id');
        $specs = ProductSpec::query()
            ->whereIn('product_id', $ids)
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
            'attr' => $this->attributeOptions($ids),
        ];
    }

    /**
     * Filterable parameters that have values in the list, in template order, with the values in option order.
     *
     * @param  Builder<Product>  $ids
     * @return array<int, array{label: string, options: array<string, string>}>
     */
    private function attributeOptions(Builder $ids): array
    {
        $fields = SpecTemplateField::query()->where('type', 'select')->where('is_filterable', true)
            ->orderBy('spec_template_id')->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');

        if ($fields->isEmpty()) {
            return [];
        }

        $used = ProductSpecValue::query()
            ->whereIn('product_id', $ids)
            ->whereIn('spec_template_field_id', $fields->keys())
            ->distinct()
            ->get(['spec_template_field_id', 'value'])
            ->groupBy('spec_template_field_id')
            ->map(fn ($rows) => $rows->pluck('value')->all());

        $result = [];
        foreach ($fields as $id => $field) {
            $values = array_values(array_intersect($field->optionList(), $used->get($id, [])));

            if ($values !== []) {
                $result[$id] = ['label' => (string) $field->localized('label'), 'options' => array_combine($values, $values)];
            }
        }

        return $result;
    }
}
