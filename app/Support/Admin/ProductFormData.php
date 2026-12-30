<?php

namespace App\Support\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SpecTemplate;
use App\Services\Catalog\ProductTemplateSwitcher;
use App\Support\Money;

/**
 * 商品表单区块（resources/views/admin/products/sections/*）需要的数据：完整编辑页和新建向导共用。
 * 校验失败返回时用提交的内容（old()）。
 */
final class ProductFormData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Product $product): array
    {
        $variants = $product->exists
            ? $product->variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'name_zh' => $v->name_zh,
                'sku' => $v->sku,
                'price' => $v->price === null ? null : number_format($v->price / 100, 2, '.', ''),
                'quantity' => $v->quantity,
                'options' => collect($v->options ?? [])->map(fn ($value, $key) => ['key' => (string) $key, 'value' => (string) $value])->values()->all(),
            ])->all()
            : [];

        // 校验失败返回时用提交的内容
        $variants = array_map(fn (array $row) => [
            ...$row,
            'options' => array_values((array) ($row['options'] ?? [])),
        ], array_values(old('variants', $variants)));

        return [
            'product' => $product,
            'variantRows' => $variants,
            'specExtraRows' => array_values((array) old('spec.extra', $product->spec?->extra ?? [])),
            'componentRows' => array_values((array) old('components', $product->exists
                ? $product->quoteComponents->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'name_zh' => $c->name_zh,
                    'component_sku' => $c->component?->sku,
                    'quantity_rule' => $c->quantity_rule->value,
                    'rule_value' => $c->rule_value,
                    'price_mode' => $c->price_mode->value,
                    'unit' => $c->unit,
                    'note' => $c->note,
                ])->all()
                : [])),
            // 配件商品输入框的候选（SKU — 名称）
            'componentOptions' => Product::query()->whereNotNull('sku')->when($product->exists, fn ($q) => $q->whereKeyNot($product->id))
                ->orderBy('name')->limit(3000)->get(['sku', 'name', 'price'])
                ->map(fn (Product $p) => ['sku' => $p->sku, 'label' => $p->name.' · '.Money::format($p->price)])->all(),
            'tierRows' => array_values((array) old('tiers', $product->exists
                ? $product->priceTiers->map(fn ($tier) => [
                    'id' => $tier->id,
                    'min_quantity' => $tier->min_quantity,
                    'price' => number_format($tier->price / 100, 2, '.', ''),
                ])->all()
                : [])),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name', 'name_zh'])
                ->mapWithKeys(fn (Brand $b) => [$b->id => $b->name_zh ? "{$b->name_zh} / {$b->name}" : $b->name])->all(),
            // 树形缩进的分类选项
            'categoryOptions' => CategoryTree::options(),
            'price' => $product->price === null ? null : Money::fromCents($product->price),
            ...self::templateData($product),
        ];
    }

    /**
     * 参数模板：当前模板和参数值、换模板弹窗的选项和会清除的内容、分类的模板和商品不一致的提示。
     *
     * @return array<string, mixed>
     */
    private static function templateData(Product $product): array
    {
        $product->loadMissing(['specTemplate.fields', 'specValues']);
        $templates = SpecTemplate::query()->with('fields')->orderBy('sort_order')->orderBy('name')->get();
        $switcher = app(ProductTemplateSwitcher::class);

        $categoryTemplates = $product->exists
            ? $product->categories->mapWithKeys(fn (Category $c) => [$c->name_zh ?: $c->name => $c->effectiveTemplate()])->filter()
            : collect();
        $mismatch = $categoryTemplates->filter(fn (SpecTemplate $t) => $t->id !== $product->spec_template_id)
            ->map(fn (SpecTemplate $t) => $t->name)->all();

        return [
            'template' => $product->specTemplate,
            'paramValues' => $product->specValues->pluck('value', 'spec_template_field_id')->all(),
            'templates' => $templates->map(fn (SpecTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'description' => $t->description,
                'uses_led_specs' => $t->uses_led_specs,
                'uses_quote_components' => $t->uses_quote_components,
                'fields' => $t->fields->count(),
                'clears' => $product->exists && $t->id !== $product->spec_template_id
                    ? ProductTemplateSwitcher::describe($switcher->impact([$product->id], $t->uses_led_specs, $t->uses_quote_components, $t->fields), true)
                    : [],
            ])->all(),
            'categoryTemplateMismatch' => $mismatch,
        ];
    }
}
