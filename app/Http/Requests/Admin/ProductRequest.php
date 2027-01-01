<?php

namespace App\Http\Requests\Admin;

use App\Enums\PriceMode;
use App\Enums\QuantityRule;
use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use App\Rules\MediaPath;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 商品表单。表单按区块提交：_sections[] 列出这次提交了哪些区块，只校验和保存这些区块，
 * 没提交的区块（例如模板不需要的报价配套、分步向导里别的步骤）保持不变。不带 _sections 时等于全部区块。
 */
class ProductRequest extends FormRequest
{
    public const MAX_IMAGES = 10;

    /**
     * 区块 => 中文名。
     */
    public const SECTIONS = [
        'basic' => '基本信息',
        'description' => '商品描述',
        'media' => '商品图片',
        'specs' => '参数',
        'pricing' => '价格与促销',
        'inventory' => '库存与物流',
        'variants' => '规格',
        'quote' => '报价配套',
        'organize' => '分类与品牌',
        'seo' => 'SEO',
        'status' => '上架状态',
    ];

    /**
     * 每个区块写入的商品字段。
     */
    private const COLUMNS = [
        'basic' => ['name', 'name_zh', 'slug', 'sku'],
        'description' => ['short_description', 'short_description_zh', 'description', 'description_zh'],
        'media' => ['images', 'image_alts'],
        'pricing' => ['price', 'compare_at_price', 'sale_percent', 'sale_starts_at', 'sale_ends_at'],
        'inventory' => ['quantity', 'stock_status', 'lead_time', 'weight'],
        'organize' => ['brand_id'],
        'seo' => ['meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh'],
        'status' => ['is_active', 'is_featured'],
    ];

    private ?SpecTemplate $resolvedTemplate = null;

    private bool $templateResolved = false;

    public function authorize(): bool
    {
        $product = $this->product();

        return $product
            ? (bool) $this->user('admin')?->can('update', $product)
            : (bool) $this->user('admin')?->can('create', Product::class);
    }

    /**
     * 这次提交的区块。
     *
     * @return list<string>
     */
    public function sections(): array
    {
        if (! $this->has('_sections')) {
            return array_keys(self::SECTIONS);
        }

        $requested = array_map('strval', array_filter((array) $this->input('_sections', []), 'is_scalar'));

        return array_values(array_intersect(array_keys(self::SECTIONS), $requested));
    }

    public function hasSection(string $section): bool
    {
        return in_array($section, $this->sections(), true);
    }

    protected function prepareForValidation(): void
    {
        // 图片选择器全部移除时会提交一个空值
        $merge = [];

        if ($this->hasSection('media')) {
            $merge['images'] = array_values(array_filter((array) $this->input('images', []), fn ($path) => is_string($path) && $path !== ''));
        }

        // SKU 去掉首尾空格
        if ($this->hasSection('basic') && is_string($this->input('sku'))) {
            $merge['sku'] = trim($this->input('sku'));
        }

        if ($this->hasSection('organize')) {
            $merge['categories'] = array_values(array_filter((array) $this->input('categories', []), fn ($id) => $id !== null && $id !== ''));
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $bySection = $this->sectionRules();
        $rules = ['_sections' => ['sometimes', 'array'], '_sections.*' => ['string']];

        foreach ($this->sections() as $section) {
            $rules = [...$rules, ...($bySection[$section] ?? [])];
        }

        return $rules;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sectionRules(): array
    {
        $product = $this->product();
        $money = ['numeric', 'min:0', 'max:1000000', 'decimal:0,2'];

        return [
            'basic' => [
                'name' => ['required', 'string', 'max:255'],
                'name_zh' => ['nullable', 'string', 'max:255'],
                'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(Product::class)->ignore($product?->id)],
                // 必填、唯一（不区分大小写）；格式见 Product::SKU_PATTERN
                'sku' => ['required', 'string', 'max:64', 'regex:'.Product::SKU_PATTERN, function (string $attribute, mixed $value, \Closure $fail) use ($product): void {
                    if (Product::skuTaken((string) $value, $product?->id)) {
                        $fail("SKU「{$value}」已被其他商品使用。");
                    }
                }],
            ],
            'description' => [
                'short_description' => ['nullable', 'string', 'max:1000'],
                'short_description_zh' => ['nullable', 'string', 'max:1000'],
                'description' => ['nullable', 'string', 'max:500000'],
                'description_zh' => ['nullable', 'string', 'max:500000'],
            ],
            'media' => [
                'images' => ['array', 'max:'.self::MAX_IMAGES],
                'images.*' => ['string', new MediaPath],
                'image_alts' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
                'image_alts.*' => ['nullable', 'string', 'max:255'],
            ],
            'specs' => [
                'spec' => ['nullable', 'array'],
                ...collect(ProductSpec::rules())->mapWithKeys(fn ($rules, $field) => ["spec.{$field}" => $rules])->all(),
                'spec.extra' => ['nullable', 'array', 'max:30'],
                'spec.extra.*.label' => ['nullable', 'string', 'max:100'],
                'spec.extra.*.value' => ['nullable', 'string', 'max:255'],
                'spec.note' => ['nullable', 'string', 'max:2000'],
                'params' => ['nullable', 'array'],
                ...collect($this->specTemplate()?->fields ?? [])->mapWithKeys(fn (SpecTemplateField $field) => ["params.{$field->id}" => $field->rules()])->all(),
            ],
            'pricing' => [
                'price' => ['required', ...$money],
                'compare_at_price' => ['nullable', ...$money],
                'sale_percent' => ['nullable', 'integer', 'min:1', 'max:90'],
                'sale_starts_at' => ['nullable', 'date'],
                'sale_ends_at' => ['nullable', 'date', Rule::when($this->filled('sale_starts_at'), 'after:sale_starts_at')],
                'tiers' => ['array', 'max:20'],
                'tiers.*.id' => ['nullable', 'integer'],
                'tiers.*.min_quantity' => ['required', 'integer', 'min:1', 'max:1000000', 'distinct'],
                'tiers.*.price' => ['required', ...$money],
            ],
            'inventory' => [
                'quantity' => ['nullable', 'integer', 'min:-100000', 'max:10000000'],
                'stock_status' => ['nullable', Rule::enum(StockStatus::class)],
                'lead_time' => ['nullable', 'string', 'max:150'],
                'weight' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            ],
            'variants' => [
                'variants' => ['array', 'max:100'],
                'variants.*.id' => ['nullable', 'integer'],
                'variants.*.name' => ['required', 'string', 'max:255'],
                'variants.*.name_zh' => ['nullable', 'string', 'max:255'],
                'variants.*.sku' => ['nullable', 'string', 'max:64', 'regex:'.Product::SKU_PATTERN, 'distinct:ignore_case'],
                'variants.*.price' => ['nullable', ...$money],
                'variants.*.quantity' => ['required', 'integer', 'min:-100000', 'max:10000000'],
                'variants.*.options' => ['array', 'max:10'],
                'variants.*.options.*.key' => ['nullable', 'string', 'max:50'],
                'variants.*.options.*.value' => ['nullable', 'string', 'max:100'],
            ],
            'quote' => [
                'components' => ['array', 'max:30'],
                'components.*.id' => ['nullable', 'integer'],
                'components.*.name' => ['required', 'string', 'max:255'],
                'components.*.name_zh' => ['nullable', 'string', 'max:255'],
                'components.*.component_sku' => ['nullable', 'string', 'max:64', Rule::exists(Product::class, 'sku')],
                'components.*.quantity_rule' => ['required', Rule::enum(QuantityRule::class)],
                'components.*.rule_value' => ['nullable', 'integer', 'min:1', 'max:100000000'],
                'components.*.price_mode' => ['required', Rule::enum(PriceMode::class)],
                'components.*.unit' => ['nullable', 'string', 'max:20'],
                'components.*.note' => ['nullable', 'string', 'max:500'],
            ],
            'organize' => [
                'brand_id' => ['nullable', 'integer', Rule::exists(Brand::class, 'id')],
                'categories' => ['array'],
                'categories.*' => ['integer', Rule::exists(Category::class, 'id')],
                // 新建时选模板；已有商品换模板走「更换模板」（会清除数据，要确认）
                'spec_template_id' => $product ? ['exclude'] : ['nullable', 'integer', Rule::exists(SpecTemplate::class, 'id')],
            ],
            'seo' => [
                'meta_title' => ['nullable', 'string', 'max:255'],
                'meta_title_zh' => ['nullable', 'string', 'max:255'],
                'meta_keywords' => ['nullable', 'string', 'max:500'],
                'meta_keywords_zh' => ['nullable', 'string', 'max:500'],
                'meta_description' => ['nullable', 'string', 'max:500'],
                'meta_description_zh' => ['nullable', 'string', 'max:500'],
            ],
            'status' => [
                'is_active' => ['boolean'],
                'is_featured' => ['boolean'],
            ],
        ];
    }

    /**
     * 用来校验和保存模板参数的模板：已有商品用它自己的模板，新建时用选择的模板。
     */
    public function specTemplate(): ?SpecTemplate
    {
        if ($this->templateResolved) {
            return $this->resolvedTemplate;
        }

        $this->templateResolved = true;
        $product = $this->product();
        $id = $product ? $product->spec_template_id : ($this->filled('spec_template_id') && is_numeric($this->input('spec_template_id')) ? (int) $this->input('spec_template_id') : null);

        return $this->resolvedTemplate = $id ? SpecTemplate::query()->with('fields')->find($id) : null;
    }

    /**
     * 新建商品时选择的模板 id。
     */
    public function templateId(): ?int
    {
        return $this->product() === null ? $this->specTemplate()?->id : null;
    }

    /**
     * 模板参数的值：参数 id => 去掉首尾空格的值（空值为 null）。
     *
     * @return array<int, string|null>
     */
    public function paramValues(): array
    {
        $input = (array) $this->input('params', []);
        $values = [];

        foreach ($this->specTemplate()?->fields ?? [] as $field) {
            $value = $input[$field->id] ?? null;
            $values[$field->id] = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        }

        return $values;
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

            foreach ((array) $this->input('components', []) as $index => $row) {
                $rule = QuantityRule::tryFrom((string) ($row['quantity_rule'] ?? ''));
                $mode = PriceMode::tryFrom((string) ($row['price_mode'] ?? ''));

                if ($rule?->needsValue() && blank($row['rule_value'] ?? null)) {
                    $validator->errors()->add("components.{$index}.rule_value", '请填写数量规则里的 N。');
                }

                // 选配项（不计数量）保存时一律按选配计价，见 componentRows()
                if ($mode === PriceMode::Charged && $rule !== QuantityRule::Optional && blank($row['component_sku'] ?? null)) {
                    $validator->errors()->add("components.{$index}.component_sku", '单独收费的配件要关联一个配件商品（填 SKU）。');
                }

                if ($product && filled($row['component_sku'] ?? null) && $product->sku === trim((string) $row['component_sku'])) {
                    $validator->errors()->add("components.{$index}.component_sku", '不能把商品自己设为配件。');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sku.required' => '请填写 SKU 编号（商品的唯一编号，例如 ISR-P3.91-500x500）。',
            'sku.regex' => Product::SKU_FORMAT_MESSAGE,
            'variants.*.sku.regex' => '规格 '.Product::SKU_FORMAT_MESSAGE,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '英文名称',
            'name_zh' => '中文名称',
            'slug' => '网址名称',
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
            ...collect(ProductSpec::labels())->mapWithKeys(fn ($label, $field) => ["spec.{$field}" => $label])->all(),
            'components.*.name' => '配套项名称（英文）',
            'components.*.component_sku' => '配件商品 SKU',
            'components.*.quantity_rule' => '数量规则',
            'components.*.rule_value' => 'N',
            'components.*.price_mode' => '计价方式',
            'components.*.note' => '说明',
            'tiers.*.min_quantity' => '起订数量',
            'tiers.*.price' => '阶梯单价',
            ...collect($this->specTemplate()?->fields ?? [])->mapWithKeys(fn (SpecTemplateField $f) => ["params.{$f->id}" => $f->label_zh ?: $f->label])->all(),
            'spec.extra.*.label' => '附加参数名称',
            'spec.extra.*.value' => '附加参数值',
            'spec.note' => '参数备注',
            'short_description' => '简短描述（英文）',
            'short_description_zh' => '简短描述（中文）',
            'description' => '详细描述（英文）',
            'description_zh' => '详细描述（中文）',
            'image_alts' => '图片说明（Alt 文字）',
            'stock_status' => '库存状态',
            'lead_time' => '交期说明',
            'categories' => '所属分类',
            'spec_template_id' => '参数模板',
            'is_active' => '在店铺前台显示',
            'is_featured' => '首页精选推荐',
        ];
    }

    /**
     * 阶梯价行，按起订数量从小到大，金额换成分。
     *
     * @return list<array{id: mixed, min_quantity: int, price: int}>
     */
    public function tierRows(): array
    {
        return collect($this->input('tiers', []))
            ->values()
            ->map(fn (array $row) => [
                'id' => $row['id'] ?? null,
                'min_quantity' => (int) $row['min_quantity'],
                'price' => (int) Money::toCents($row['price']),
            ])
            ->sortBy('min_quantity')
            ->values()
            ->all();
    }

    /**
     * 报价配套清单行。配件 SKU 换成商品 ID；选配项不计数量也不计价。
     *
     * @return list<array<string, mixed>>
     */
    public function componentRows(): array
    {
        $rows = collect($this->input('components', []))->values();
        $skus = $rows->pluck('component_sku')->filter()->map(fn ($sku) => trim((string) $sku))->unique()->all();
        $ids = $skus === [] ? collect() : Product::query()->whereIn('sku', $skus)->pluck('id', 'sku');

        return $rows->map(function (array $row) use ($ids): array {
            $rule = QuantityRule::from((string) $row['quantity_rule']);
            $mode = $rule === QuantityRule::Optional ? PriceMode::Optional : PriceMode::from((string) $row['price_mode']);
            $sku = filled($row['component_sku'] ?? null) ? trim((string) $row['component_sku']) : null;

            return [
                'id' => $row['id'] ?? null,
                'name' => trim((string) $row['name']),
                'name_zh' => filled($row['name_zh'] ?? null) ? trim((string) $row['name_zh']) : null,
                'component_product_id' => $sku ? $ids->get($sku) : null,
                'quantity_rule' => $rule->value,
                'rule_value' => $rule->needsValue() ? (int) $row['rule_value'] : null,
                'price_mode' => $mode->value,
                'unit' => filled($row['unit'] ?? null) ? trim((string) $row['unit']) : 'pcs',
                'note' => filled($row['note'] ?? null) ? trim((string) $row['note']) : null,
            ];
        })->all();
    }

    /**
     * LED 参数。全部为空时返回 null（不保存参数记录）。
     *
     * @return array<string, mixed>|null
     */
    public function specData(): ?array
    {
        $input = (array) $this->input('spec', []);
        $data = ProductSpec::attributesFrom($input);

        $data['extra'] = collect($input['extra'] ?? [])
            ->map(fn ($row) => ['label' => trim((string) ($row['label'] ?? '')), 'value' => trim((string) ($row['value'] ?? ''))])
            ->filter(fn ($row) => $row['label'] !== '' && $row['value'] !== '')
            ->values()
            ->all() ?: null;
        $data['note'] = filled($input['note'] ?? null) ? trim((string) $input['note']) : null;

        return array_filter($data, fn ($value) => $value !== null) === [] ? null : $data;
    }

    public function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    /**
     * 这次提交的区块对应的商品字段。
     *
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        $columns = array_merge(...array_map(fn (string $section) => self::COLUMNS[$section] ?? [], $this->sections()));

        return array_intersect_key($this->allProductData(), array_flip($columns));
    }

    /**
     * @return array<string, mixed>
     */
    private function allProductData(): array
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
            'stock_status' => $this->filled('stock_status') ? (string) $this->input('stock_status') : StockStatus::InStock->value,
            'lead_time' => $text('lead_time'),
            'weight' => $this->filled('weight') ? (int) $this->input('weight') : null,
            'images' => $this->input('images', []),
            'image_alts' => $this->imageAlts(),
            'brand_id' => $this->filled('brand_id') ? (int) $this->input('brand_id') : null,
            'is_active' => $this->boolean('is_active'),
            'is_featured' => $this->boolean('is_featured'),
            'meta_title' => $text('meta_title'),
            'meta_title_zh' => $text('meta_title_zh'),
            'meta_keywords' => $text('meta_keywords'),
            'meta_keywords_zh' => $text('meta_keywords_zh'),
            'meta_description' => $text('meta_description'),
            'meta_description_zh' => $text('meta_description_zh'),
        ];
    }

    /**
     * 图片 Alt 文字，和 images 按位置一一对应；全部为空时返回 null。
     *
     * @return list<string|null>|null
     */
    private function imageAlts(): ?array
    {
        $alts = array_values((array) $this->input('image_alts', []));
        $result = array_map(fn ($i) => filled($alts[$i] ?? null) ? trim((string) $alts[$i]) : null, array_keys($this->input('images', [])));

        return array_filter($result) === [] ? null : $result;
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
