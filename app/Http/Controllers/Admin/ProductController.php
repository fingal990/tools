<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InquiryStatus;
use App\Enums\StockStatus;
use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\SpecTemplate;
use App\Services\Catalog\CatalogCsv;
use App\Services\Catalog\ProductDuplicator;
use App\Services\Catalog\ProductFormSaver;
use App\Services\Catalog\ProductTemplateSwitcher;
use App\Support\Admin\HasManySync;
use App\Support\Admin\ListQuery;
use App\Support\Admin\ProductFormData;
use App\Support\StoreSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            'missing_sku' => ['缺少 SKU', fn (Builder $q) => $q->missingSku()],
        ];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : 'all';

        $query = Product::query()->with([
            'brand:id,name',
            'variants',
            'categories' => fn ($q) => $q->orderBy('sort_order')->orderBy('name')->select(['categories.id', 'name', 'name_zh']),
            'specTemplate:id,name',
        ]);
        $tabs[$tab][1]($query);

        $list = ListQuery::for($query, $request)
            ->search(['name', 'name_zh', 'sku'])
            ->filter('brand', fn (Builder $q, mixed $v) => $q->where('brand_id', (int) $v))
            ->filter('category', fn (Builder $q, mixed $v) => $q->whereHas('categories', fn ($c) => $c->whereKey((int) $v)))
            ->sorts(['updated' => 'updated_at', 'sku' => 'sku', 'name' => 'name', 'price' => 'price', 'stock' => 'quantity'], default: 'updated', defaultDirection: 'desc');
        $counts = collect($tabs)->map(fn (array $t) => [$t[0], $t[1](Product::query())->count()]);

        // 「缺少 SKU」只在有这样的商品（或正在看这个标签）时显示
        if ($counts['missing_sku'][1] === 0 && $tab !== 'missing_sku') {
            $counts->forget('missing_sku');
        }

        return view('admin.products.index', [
            'products' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'tabs' => $counts->all(),
            'search' => trim((string) $request->query('q', '')),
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

    public function store(ProductRequest $request, ProductFormSaver $saver): RedirectResponse
    {
        $product = $saver->create($request);

        return redirect()->route('admin.products.edit', $product)->with('success', '商品已创建。');
    }

    public function edit(Product $product): View
    {
        $this->authorize('view', $product);

        return $this->studio($product->load(['variants', 'categories', 'spec', 'priceTiers', 'quoteComponents.component']));
    }

    public function update(ProductRequest $request, Product $product, ProductFormSaver $saver): RedirectResponse
    {
        $saver->update($request, $product);

        // 在完整编辑页保存（含上架状态）后，新建向导就算完成
        if ($product->setup_step !== null && $request->hasSection('status')) {
            $product->forceFill(['setup_step' => null])->save();
        }

        return redirect()->route('admin.products.edit', $product)->with('success', '商品已保存。');
    }

    /**
     * 复制商品：新商品未上架，名称加 (Copy)，SKU 设为「原 SKU-COPY」，跳到它的编辑页。
     */
    public function duplicate(Product $product, ProductDuplicator $duplicator): RedirectResponse
    {
        $this->authorize('view', $product);
        $this->authorize('create', Product::class);

        $copy = $duplicator->duplicate($product);

        return redirect()->route('admin.products.edit', $copy)->with('success', $copy->missingSku()
            ? "已复制「{$product->name}」。新商品未上架，请填写 SKU 后再上架。"
            : "已复制「{$product->name}」。新商品未上架，SKU 暂时设为 {$copy->sku}，请改成正式编号后再上架。");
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

    private function studio(Product $product): View
    {
        return view('admin.products.studio', [...ProductFormData::for($product), 'inquiries' => $this->inquiries($product)]);
    }

    /**
     * 编辑页侧栏「询盘」：这个商品收到的询盘数、各状态数量和最近 5 条。没有查看询盘权限时为 null。
     *
     * @return array{total: int, counts: list<array{status: InquiryStatus, count: int}>, recent: Collection<int, ContactMessage>}|null
     */
    private function inquiries(Product $product): ?array
    {
        if (! $product->exists || ! $this->admin()->can('viewAny', ContactMessage::class)) {
            return null;
        }

        $counts = ContactMessage::query()->where('product_id', $product->id)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'total' => (int) $counts->sum(),
            'counts' => collect(InquiryStatus::cases())
                ->filter(fn (InquiryStatus $s) => (int) $counts->get($s->value, 0) > 0)
                ->map(fn (InquiryStatus $s) => ['status' => $s, 'count' => (int) $counts->get($s->value)])
                ->values()->all(),
            'recent' => ContactMessage::query()->where('product_id', $product->id)->latest()->latest('id')->limit(5)->get(),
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
