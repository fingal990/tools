<?php

namespace App\Http\Requests\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Rules\MediaPath;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    public const MAX_IMAGES = 10;

    public function authorize(): bool
    {
        $product = $this->product();

        return $product
            ? (bool) $this->user('admin')?->can('update', $product)
            : (bool) $this->user('admin')?->can('create', Product::class);
    }

    protected function prepareForValidation(): void
    {
        // 图片选择器全部移除时会提交一个空值
        $this->merge([
            'images' => array_values(array_filter((array) $this->input('images', []), fn ($path) => is_string($path) && $path !== '')),
            'categories' => array_values(array_filter((array) $this->input('categories', []), fn ($id) => $id !== null && $id !== '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->product();
        $money = ['numeric', 'min:0', 'max:1000000', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'name_zh' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(Product::class)->ignore($product?->id)],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique(Product::class)->ignore($product?->id)],
            'short_description' => ['nullable', 'string', 'max:1000'],
            'short_description_zh' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:500000'],
            'description_zh' => ['nullable', 'string', 'max:500000'],
            'price' => ['required', ...$money],
            'compare_at_price' => ['nullable', ...$money],
            'sale_percent' => ['nullable', 'integer', 'min:1', 'max:90'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date', Rule::when($this->filled('sale_starts_at'), 'after:sale_starts_at')],
            'quantity' => ['nullable', 'integer', 'min:-100000', 'max:10000000'],
            'weight' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'images' => ['array', 'max:'.self::MAX_IMAGES],
            'images.*' => ['string', new MediaPath],
            'brand_id' => ['nullable', 'integer', Rule::exists(Brand::class, 'id')],
            'categories' => ['array'],
            'categories.*' => ['integer', Rule::exists(Category::class, 'id')],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_title_zh' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_description_zh' => ['nullable', 'string', 'max:500'],
            'variants' => ['array', 'max:100'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['required', 'string', 'max:255'],
            'variants.*.name_zh' => ['nullable', 'string', 'max:255'],
            'variants.*.sku' => ['nullable', 'string', 'max:64', 'distinct:ignore_case'],
            'variants.*.price' => ['nullable', ...$money],
            'variants.*.quantity' => ['required', 'integer', 'min:-100000', 'max:10000000'],
            'variants.*.options' => ['array', 'max:10'],
            'variants.*.options.*.key' => ['nullable', 'string', 'max:50'],
            'variants.*.options.*.value' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * 规格 SKU 不能和其他规格重复（数据库唯一索引）。
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $product = $this->product();

            foreach ((array) $this->input('variants', []) as $index => $row) {
                $sku = trim((string) ($row['sku'] ?? ''));

                if ($sku === '') {
                    continue;
                }

                $own = $product && filled($row['id'] ?? null)
                    ? ProductVariant::query()->where('product_id', $product->id)->whereKey((int) $row['id'])->value('id')
                    : null;

                $taken = ProductVariant::query()->where('sku', $sku)->when($own, fn ($q) => $q->whereKeyNot($own))->exists();

                if ($taken) {
                    $validator->errors()->add("variants.{$index}.sku", "SKU「{$sku}」已被其他规格使用。");
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '英文名称',
            'name_zh' => '中文名称',
            'slug' => 'URL 别名',
            'sku' => 'SKU',
            'price' => '销售价格',
            'compare_at_price' => '划线原价',
            'sale_percent' => '折扣比例',
            'sale_starts_at' => '折扣开始时间',
            'sale_ends_at' => '折扣结束时间',
            'quantity' => '库存数量',
            'weight' => '重量',
            'images' => '商品图片',
            'images.*' => '商品图片',
            'brand_id' => '品牌',
            'categories.*' => '分类',
            'variants.*.name' => '规格名称（英文）',
            'variants.*.sku' => '规格 SKU',
            'variants.*.price' => '规格价格',
            'variants.*.quantity' => '规格库存',
        ];
    }

    public function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        $text = fn (string $key) => filled($this->input($key)) ? (string) $this->input($key) : null;

        return [
            'name' => (string) $this->input('name'),
            'name_zh' => $text('name_zh'),
            'slug' => $text('slug'),
            'sku' => $text('sku'),
            'short_description' => $text('short_description'),
            'short_description_zh' => $text('short_description_zh'),
            'description' => $text('description'),
            'description_zh' => $text('description_zh'),
            'price' => (int) Money::toCents($this->input('price')),
            'compare_at_price' => Money::toCents($this->input('compare_at_price')),
            'sale_percent' => $this->filled('sale_percent') ? (int) $this->input('sale_percent') : null,
            'sale_starts_at' => $this->date('sale_starts_at'),
            'sale_ends_at' => $this->date('sale_ends_at'),
            'quantity' => (int) $this->input('quantity', 0),
            'weight' => $this->filled('weight') ? (int) $this->input('weight') : null,
            'images' => $this->input('images', []),
            'brand_id' => $this->filled('brand_id') ? (int) $this->input('brand_id') : null,
            'is_active' => $this->boolean('is_active'),
            'is_featured' => $this->boolean('is_featured'),
            'meta_title' => $text('meta_title'),
            'meta_title_zh' => $text('meta_title_zh'),
            'meta_description' => $text('meta_description'),
            'meta_description_zh' => $text('meta_description_zh'),
        ];
    }

    /**
     * @return list<int>
     */
    public function categoryIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->input('categories', []))));
    }

    /**
     * 规格行：金额换成分，属性键值对换成 {"颜色": "红"}。
     *
     * @return list<array<string, mixed>>
     */
    public function variantRows(): array
    {
        return collect($this->input('variants', []))->values()->map(function (array $row): array {
            $options = collect($row['options'] ?? [])
                ->filter(fn ($pair) => filled($pair['key'] ?? null) && filled($pair['value'] ?? null))
                ->mapWithKeys(fn ($pair) => [trim((string) $pair['key']) => trim((string) $pair['value'])])
                ->all();

            return [
                'id' => $row['id'] ?? null,
                'name' => (string) $row['name'],
                'name_zh' => filled($row['name_zh'] ?? null) ? (string) $row['name_zh'] : null,
                'sku' => filled($row['sku'] ?? null) ? trim((string) $row['sku']) : null,
                'price' => Money::toCents($row['price'] ?? null),
                'quantity' => (int) $row['quantity'],
                'options' => $options === [] ? null : $options,
            ];
        })->all();
    }
}
