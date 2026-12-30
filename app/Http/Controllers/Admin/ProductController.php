<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockStatus;
use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\SpecTemplate;
use App\Services\Catalog\CatalogCsv;
use App\Services\Catalog\ProductTemplateSwitcher;
use App\Support\Admin\CategoryTree;
use App\Support\Admin\HasManySync;
use App\Support\Admin\ListQuery;
use App\Support\Money;
use App\Support\StoreSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends AdminController
{
    use TogglesFields;

    public function index(Request $request, StoreSettings $settings): View
    {
        $this->authorize('viewAny', Product::class);

        $threshold = $settings->lowStockThreshold();
        $tabs = [
            'all' => ['全部商品', fn (Builder $q) => $q],
            'active' => ['在售中', fn (Builder $q) => $q->where('is_active', true)],
            'featured' => ['首页精选', fn (Builder $q) => $q->where('is_featured', true)],
            'low_stock' => ['低库存', fn (Builder $q) => self::lowStock($q, $threshold)],
            'inactive' => ['已下架', fn (Builder $q) => $q->where('is_active', false)],
        ];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : 'all';

        $query = Product::query()->with(['brand', 'variants']);
        $tabs[$tab][1]($query);

        $list = ListQuery::for($query, $request)
            ->search(['name', 'name_zh', 'sku'])
            ->filter('brand', fn (Builder $q, mixed $v) => $q->where('brand_id', (int) $v))
            ->filter('category', fn (Builder $q, mixed $v) => $q->whereHas('categories', fn ($c) => $c->whereKey((int) $v)))
            ->sorts(['updated' => 'updated_at', 'name' => 'name', 'price' => 'price', 'stock' => 'quantity'], default: 'updated', defaultDirection: 'desc');

        return view('admin.products.index', [
            'products' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'tabs' => collect($tabs)->map(fn (array $t) => [$t[0], $t[1](Product::query())->count()])->all(),
            'threshold' => $threshold,
            'stats' => [
                'total' => Product::query()->count(),
                'active' => Product::query()->where('is_active', true)->count(),
                'units' => (int) Product::query()->whereDoesntHave('variants')->sum('quantity') + (int) ProductVariant::query()->sum('quantity'),
                'low' => self::lowStock(Product::query(), $threshold)->count(),
            ],
            'brands' => Brand::query()->orderBy('name')->pluck('name', 'id'),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'name_zh']),
            'specTemplates' => SpecTemplate::options(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return $this->studio(new Product(['is_active' => true, 'quantity' => 0, 'images' => []]));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request): Product {
            // 只提交了部分区块时（例如分步向导的第一步），其余字段用默认值：价格 0、未上架
            $product = Product::query()->create([
                'price' => 0, 'quantity' => 0, 'images' => [], 'is_active' => false,
                ...$request->productData(),
                'spec_template_id' => $request->templateId(),
            ]);
            $this->saveSections($request, $product);

            return $product;
        });

        return redirect()->route('admin.products.edit', $product)->with('success', '商品已创建。');
    }

    public function edit(Product $product): View
    {
        $this->authorize('view', $product);

        return $this->studio($product->load(['variants', 'categories', 'spec', 'priceTiers', 'quoteComponents.component']));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product): void {
            $product->update($request->productData());
            $this->saveSections($request, $product);
        });

        return redirect()->route('admin.products.edit', $product)->with('success', '商品已保存。');
    }

    public function toggle(Request $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        return $this->toggleField($request, $product, ['is_active', 'is_featured']);
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $product->delete();

        return redirect()->route('admin.products.index')->with('success', '商品已删除。');
    }

    /**
     * 批量设置：只改 apply[] 里勾选的项目（库存状态、交期、上架、LED 参数、阶梯价）。
     */
    public function bulkUpdate(Request $request, ProductTemplateSwitcher $switcher): RedirectResponse
    {
        $this->authorize('update', Product::class);

        $productFields = ['stock_status', 'lead_time', 'is_active'];
        $specFields = ['pixel_pitch', 'cabinet_width', 'cabinet_height', 'encapsulation', 'environment'];
        $allowed = [...$productFields, ...$specFields, 'price_tiers', 'spec_template_id'];
        $apply = array_values(array_intersect((array) $request->input('apply', []), $allowed));
        $specRules = ProductSpec::rules();
        // 勾选了的项目必填并按规则校验；没勾选的忽略
        $required = fn (string $field, array $rules) => in_array($field, $apply, true)
            ? ['required', ...array_values(array_filter($rules, fn ($rule) => $rule !== 'nullable'))]
            : ['nullable'];

        $data = $request->validateWithBag('bulk', [
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
            'apply' => ['required', 'array', 'min:1'],
            'apply.*' => [Rule::in($allowed)],
            'stock_status' => $required('stock_status', [Rule::enum(StockStatus::class)]),
            'lead_time' => ['nullable', 'string', 'max:150'],
            'is_active' => $required('is_active', ['boolean']),
            'pixel_pitch' => $required('pixel_pitch', $specRules['pixel_pitch']),
            'cabinet_width' => $required('cabinet_width', $specRules['cabinet_width']),
            'cabinet_height' => $required('cabinet_height', $specRules['cabinet_height']),
            'encapsulation' => $required('encapsulation', $specRules['encapsulation']),
            'environment' => $required('environment', $specRules['environment']),
            'spec_template_id' => $required('spec_template_id', ['integer', Rule::exists(SpecTemplate::class, 'id')]),
            'price_tiers' => ['nullable', 'string', 'max:500', 'regex:/^\s*\d+\s*:\s*\d+(\.\d{1,2})?\s*(;\s*\d+\s*:\s*\d+(\.\d{1,2})?\s*)*;?\s*$/'],
        ], [
            'apply.required' => '请至少勾选一项要修改的内容。',
            'ids.required' => '请先在列表里选择商品。',
            'price_tiers.regex' => '阶梯价格式为「起订数量:单价」，用分号分隔，例如 1:155;10:149。',
        ], [
            'stock_status' => '库存状态', 'is_active' => '上架状态', 'pixel_pitch' => '点间距', 'cabinet_width' => '箱体宽度',
            'cabinet_height' => '箱体高度', 'encapsulation' => '封装工艺', 'environment' => '使用环境', 'price_tiers' => '阶梯价格', 'spec_template_id' => '参数模板',
        ]);

        $productValues = [];

        foreach (array_intersect($productFields, $apply) as $field) {
            $productValues[$field] = match ($field) {
                'is_active' => (bool) $data['is_active'],
                'lead_time' => filled($data['lead_time'] ?? null) ? trim((string) $data['lead_time']) : null,
                default => $data[$field],
            };
        }

        $specValues = ProductSpec::attributesFrom(array_intersect_key($data, array_flip(array_intersect($specFields, $apply))));
        $tiers = in_array('price_tiers', $apply, true) ? CatalogCsv::parseTiers((string) ($data['price_tiers'] ?? '')) : null;

        $products = Product::query()->with('specTemplate')->whereKey($data['ids'])->get();
        $template = in_array('spec_template_id', $apply, true) ? SpecTemplate::query()->find((int) $data['spec_template_id']) : null;
        $skipped = 0;

        DB::transaction(function () use ($products, $productValues, $specValues, $tiers, $template, $switcher, &$skipped): void {
            foreach ($products as $product) {
                if ($productValues !== []) {
                    $product->update($productValues);
                }

                // 先换模板（清除新模板用不到的数据），再写 LED 参数
                if ($template && $template->id !== $product->spec_template_id) {
                    $switcher->switch($product, $template);
                    $product->setRelation('specTemplate', $template);
                }

                if ($specValues !== []) {
                    if ($product->usesLedSpecs()) {
                        $product->spec()->updateOrCreate([], $specValues);
                    } else {
                        $skipped++;
                    }
                }

                if ($tiers !== null) {
                    HasManySync::sync($product->priceTiers(), $tiers);
                }
            }
        });

        return back()->with('success', "已批量设置 {$products->count()} 个商品。".($skipped > 0 ? "其中 {$skipped} 个商品的参数模板不用 LED 核心参数，没有写入 LED 参数。" : ''));
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', Product::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $products = Product::query()->whereKey($ids)->get();
        $products->each->delete();

        return redirect()->route('admin.products.index')->with('success', "已删除 {$products->count()} 个商品。");
    }

    /**
     * 自身库存低（没有规格时），或者有规格库存低。按订单生产的商品不算。
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function lowStock(Builder $query, int $threshold): Builder
    {
        return $query->where('stock_status', '!=', StockStatus::MadeToOrder->value)->where(fn (Builder $q) => $q
            ->where(fn (Builder $own) => $own->whereDoesntHave('variants')->where('quantity', '<=', $threshold))
            ->orWhereHas('variants', fn (Builder $v) => $v->where('quantity', '<=', $threshold)));
    }

    /**
     * 分类、规格、阶梯价、报价配套、参数等附属数据：只保存这次提交了的区块，和商品在同一个事务里。
     */
    private function saveSections(ProductRequest $request, Product $product): void
    {
        $product->load('specTemplate');

        if ($request->hasSection('organize')) {
            $product->categories()->sync($request->categoryIds());
        }

        if ($request->hasSection('variants')) {
            HasManySync::sync($product->variants(), $request->variantRows());
        }

        if ($request->hasSection('pricing')) {
            HasManySync::sync($product->priceTiers(), $request->tierRows());
        }

        if ($request->hasSection('quote') && $product->usesQuoteComponents()) {
            HasManySync::sync($product->quoteComponents(), $request->componentRows());
        }

        if ($request->hasSection('specs')) {
            $this->saveSpecs($request, $product);
        }
    }

    /**
     * LED 核心参数（模板不用时不保存）、附加参数、参数备注和模板参数值。
     */
    private function saveSpecs(ProductRequest $request, Product $product): void
    {
        $spec = $request->specData() ?? [];

        if (! $product->usesLedSpecs()) {
            $spec = array_diff_key($spec, array_flip(ProductSpec::FIELDS));
        }

        if (array_filter($spec, fn ($value) => $value !== null) === []) {
            $product->spec()->delete();
        } else {
            $product->spec()->updateOrCreate([], $spec);
        }

        $values = $request->paramValues();

        foreach ($values as $fieldId => $value) {
            if ($value === null) {
                $product->specValues()->where('spec_template_field_id', $fieldId)->delete();
            } else {
                $product->specValues()->updateOrCreate(['spec_template_field_id' => $fieldId], ['value' => $value]);
            }
        }

        // 不属于现在模板的值（例如以前的模板留下的）
        $product->specValues()->whereNotIn('spec_template_field_id', array_keys($values))->delete();
    }

    private function studio(Product $product): View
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

        return view('admin.products.studio', [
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
            ...$this->templateData($product),
        ]);
    }

    /**
     * 参数模板：当前模板和参数值、换模板弹窗的选项和会清除的内容、分类的模板和商品不一致的提示。
     *
     * @return array<string, mixed>
     */
    private function templateData(Product $product): array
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

    /**
     * 更换参数模板：清除新模板用不到的数据（LED 核心参数、报价配套、不属于新模板的参数值）。
     */
    public function switchTemplate(Request $request, Product $product, ProductTemplateSwitcher $switcher): RedirectResponse
    {
        $this->authorize('update', $product);

        $data = $request->validate(
            ['spec_template_id' => ['required', 'integer', Rule::exists(SpecTemplate::class, 'id')]],
            [], ['spec_template_id' => '参数模板'],
        );
        $template = SpecTemplate::query()->findOrFail((int) $data['spec_template_id']);

        if ($template->id === $product->spec_template_id) {
            return redirect()->route('admin.products.edit', $product)->with('success', "已经是「{$template->name}」模板。");
        }

        $cleared = ProductTemplateSwitcher::describe($switcher->switch($product, $template), true);

        return redirect()->route('admin.products.edit', $product)
            ->with('success', "已换成「{$template->name}」模板".($cleared === [] ? '。' : '，已清除：'.implode('、', $cleared).'。'));
    }
}
