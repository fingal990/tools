<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\ProductSpecValue;
use App\Models\QuoteComponent;
use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 商品换参数模板，或者模板本身改了（关掉开关、删了参数、改了选项）时，清除模板用不到的数据：
 * - 模板不用 LED 核心参数：product_specs 的固定字段清空（附加参数和参数备注保留，都空了就删除这一行）；
 * - 模板不用报价配套：删除报价配套清单；
 * - 模板参数值：不属于模板的、在参数现在的类型和选项下无效的值删除。
 *
 * 单个商品换模板、批量设置、CSV 导入、保存模板都走这里。impact() 先算出会清除多少，用来在界面上确认。
 */
final class ProductTemplateSwitcher
{
    private const CHUNK = 500;

    /**
     * 给商品换模板并清除新模板用不到的数据。返回清除了什么。
     *
     * @return array{led: int, quote: int, values: int}
     */
    public function switch(Product $product, SpecTemplate $template): array
    {
        return DB::transaction(function () use ($product, $template): array {
            $impact = $this->impactOf([$product->id], $template);
            $product->forceFill(['spec_template_id' => $template->id])->save();
            $this->clean([$product->id], $template);

            return $impact;
        });
    }

    /**
     * 按模板（当前保存的状态）清理一批商品。调用方负责事务。
     *
     * @param  list<int>  $productIds
     */
    public function clean(array $productIds, SpecTemplate $template): void
    {
        $fields = $template->fields()->get();

        foreach (array_chunk(array_values(array_unique($productIds)), self::CHUNK) as $ids) {
            if (! $template->uses_led_specs) {
                ProductSpec::query()->whereIn('product_id', $ids)->update(array_fill_keys(ProductSpec::FIELDS, null));
                ProductSpec::query()->whereIn('product_id', $ids)->whereNull('extra')->whereNull('note')->delete();
            }

            if (! $template->uses_quote_components) {
                QuoteComponent::query()->whereIn('product_id', $ids)->delete();
            }

            $invalid = $this->invalidValues($ids, $fields);

            foreach (array_chunk($invalid->all(), self::CHUNK) as $valueIds) {
                ProductSpecValue::query()->whereKey($valueIds)->delete();
            }
        }
    }

    /**
     * 按模板现在保存的状态清理会清除多少。
     *
     * @param  list<int>  $productIds
     * @return array{led: int, quote: int, values: int}
     */
    public function impactOf(array $productIds, SpecTemplate $template): array
    {
        return $this->impact($productIds, $template->uses_led_specs, $template->uses_quote_components, $template->fields()->get());
    }

    /**
     * 换成（或改成）这样的模板会清除多少：led = LED 核心参数会被清空的商品数，quote = 报价配套会被删除的商品数，
     * values = 会被删除的模板参数值个数。$fields 可以是还没保存的参数（保留的参数带 id）。
     *
     * @param  list<int>  $productIds
     * @param  Collection<int, SpecTemplateField>  $fields
     * @return array{led: int, quote: int, values: int}
     */
    public function impact(array $productIds, bool $usesLedSpecs, bool $usesQuoteComponents, Collection $fields): array
    {
        $result = ['led' => 0, 'quote' => 0, 'values' => 0];

        foreach (array_chunk(array_values(array_unique($productIds)), self::CHUNK) as $ids) {
            if (! $usesLedSpecs) {
                $result['led'] += ProductSpec::query()->whereIn('product_id', $ids)
                    ->where(function ($q): void {
                        foreach (ProductSpec::FIELDS as $column) {
                            $q->orWhereNotNull($column);
                        }
                    })->count();
            }

            if (! $usesQuoteComponents) {
                $result['quote'] += QuoteComponent::query()->whereIn('product_id', $ids)->distinct()->count('product_id');
            }

            $result['values'] += $this->invalidValues($ids, $fields)->count();
        }

        return $result;
    }

    /**
     * 界面上的说明，例如「3 个商品的 LED 核心参数、2 个商品的报价配套清单」。没有影响时返回空数组。
     *
     * @param  array{led: int, quote: int, values: int}  $impact
     * @return list<string>
     */
    public static function describe(array $impact, bool $single = false): array
    {
        $lines = [];

        if ($impact['led'] > 0) {
            $lines[] = $single ? 'LED 核心参数（点间距、箱体尺寸等）' : "{$impact['led']} 个商品的 LED 核心参数（点间距、箱体尺寸等）";
        }

        if ($impact['quote'] > 0) {
            $lines[] = $single ? '报价配套清单' : "{$impact['quote']} 个商品的报价配套清单";
        }

        if ($impact['values'] > 0) {
            $lines[] = "{$impact['values']} 个已填写的模板参数值";
        }

        return $lines;
    }

    /**
     * 不属于这组参数、或者在参数现在的类型和选项下无效的值的 id。
     *
     * @param  list<int>  $productIds
     * @param  Collection<int, SpecTemplateField>  $fields
     * @return Collection<int, int>
     */
    private function invalidValues(array $productIds, Collection $fields): Collection
    {
        $byId = $fields->filter(fn (SpecTemplateField $f) => $f->id !== null)->keyBy('id');

        return ProductSpecValue::query()->whereIn('product_id', $productIds)->get(['id', 'spec_template_field_id', 'value'])
            ->filter(function (ProductSpecValue $value) use ($byId): bool {
                $field = $byId->get($value->spec_template_field_id);

                return $field === null || ! $field->accepts((string) $value->value);
            })
            ->map(fn (ProductSpecValue $value) => (int) $value->id)
            ->values();
    }
}
