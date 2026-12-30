<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ProductSetupRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\SpecTemplate;
use App\Services\Catalog\ProductFormSaver;
use App\Services\Catalog\ProductTemplateSwitcher;
use App\Support\Admin\CategoryTree;
use App\Support\Admin\ProductFormData;
use App\Support\Admin\ProductSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 新建商品分步向导：第一步创建「未上架」商品，之后每点一次「下一步」都保存当前这一步。
 * 编辑已有商品仍然用完整编辑页（ProductController::edit）。
 */
class ProductSetupController extends AdminController
{
    public function create(): View
    {
        $this->authorize('create', Product::class);

        return $this->page(new Product(['is_active' => false, 'images' => []]), ProductSetup::FIRST);
    }

    public function store(ProductSetupRequest $request, ProductFormSaver $saver): RedirectResponse
    {
        $product = $saver->create($request, ['is_active' => false, 'setup_step' => ProductSetup::FIRST]);

        // 只有新增权限、没有编辑权限：后面的步骤打不开
        if (! $this->admin()->can('update', $product)) {
            $product->forceFill(['setup_step' => ProductSetup::next(ProductSetup::FIRST, $product->specTemplate)])->save();

            return redirect()->route('admin.products.index')->with('success', "商品「{$product->name}」已创建（未上架）。你没有编辑商品的权限，后面的资料请有权限的同事填写。");
        }

        return $this->advance($request, $product->load('specTemplate'), ProductSetup::FIRST)
            ->with('success', "商品「{$product->name}」已创建（未上架），继续填写下一步。");
    }

    public function show(Product $product, int $step): View|RedirectResponse
    {
        $this->authorize('update', $product);
        $product->load('specTemplate');

        if (! ProductSetup::reachable($product, $step)) {
            return redirect()->route('admin.products.setup', [$product, $product->setup_step ?? ProductSetup::FIRST]);
        }

        return $this->page($product, $step);
    }

    public function update(ProductSetupRequest $request, Product $product, int $step, ProductFormSaver $saver, ProductTemplateSwitcher $switcher): RedirectResponse
    {
        $product->load('specTemplate');

        if (! ProductSetup::reachable($product, $step)) {
            return redirect()->route('admin.products.setup', [$product, $product->setup_step ?? ProductSetup::FIRST]);
        }

        DB::transaction(function () use ($request, $product, $saver, $switcher): void {
            $template = $request->chosenTemplate();

            if ($template && $template->id !== $product->spec_template_id) {
                $switcher->switch($product, $template);
                $product->setRelation('specTemplate', $template);
            }

            $saver->update($request, $product);
        });

        return $this->advance($request, $product, $step);
    }

    /**
     * 保存后去哪里：_go = prev 上一步、edit 完整编辑页、数字 = 那一步，默认下一步；最后一步完成向导。
     */
    private function advance(ProductSetupRequest $request, Product $product, int $step): RedirectResponse
    {
        $next = ProductSetup::next($step, $product->specTemplate);
        $go = (string) $request->input('_go', '');

        if ($product->setup_step !== null) {
            // 最后一步点「上架」或「暂不上架」完成向导；其余情况记下到过的最远一步
            $finished = $next === null && $go === '';
            $product->forceFill(['setup_step' => $finished ? null : max($product->setup_step, $next ?? $step)])->save();
        }

        if ($go === 'edit') {
            return redirect()->route('admin.products.edit', $product)->with('success', '已保存。');
        }

        if ($go === 'prev') {
            return redirect()->route('admin.products.setup', [$product, ProductSetup::previous($step, $product->specTemplate) ?? ProductSetup::FIRST]);
        }

        if (ctype_digit($go) && ProductSetup::reachable($product, (int) $go)) {
            return redirect()->route('admin.products.setup', [$product, (int) $go]);
        }

        if ($next === null) {
            return redirect()->route('admin.products.edit', $product)
                ->with('success', $product->is_active ? '商品已上架，可以在前台查看。' : '商品已保存，暂不上架。需要时在编辑页打开「在店铺前台显示」。');
        }

        return redirect()->route('admin.products.setup', [$product, $next]);
    }

    private function page(Product $product, int $step): View
    {
        $template = $product->specTemplate;

        return view('admin.products.setup', [
            ...ProductFormData::for($product),
            'step' => $step,
            'steps' => ProductSetup::steps($template),
            'categoryChoices' => $step === ProductSetup::FIRST ? $this->categoryChoices() : [],
            'checklist' => $step === ProductSetup::LAST ? ProductSetup::checklist($product) : [],
            'defaultTemplateId' => $product->spec_template_id ?? SpecTemplate::preset(SpecTemplate::OTHER)?->id,
        ]);
    }

    /**
     * 第一步的分类列表（树形顺序）和每个分类实际使用的模板（自己的，或沿用上级的）。
     *
     * @return list<array{id: int, label: string, depth: int, template_id: int|null}>
     */
    private function categoryChoices(): array
    {
        $inherited = [];

        return array_map(function (array $row) use (&$inherited): array {
            /** @var Category $category */
            $category = $row['category'];
            $templateId = $category->spec_template_id ?: ($row['depth'] > 0 ? ($inherited[$row['depth'] - 1] ?? null) : null);
            $inherited[$row['depth']] = $templateId;

            return [
                'id' => $category->id,
                'label' => CategoryTree::label($category),
                'depth' => $row['depth'],
                'template_id' => $templateId ? (int) $templateId : null,
                'active' => (bool) $category->is_active,
            ];
        }, CategoryTree::flatten(CategoryTree::query()->get(['id', 'parent_id', 'name', 'name_zh', 'sort_order', 'is_active', 'spec_template_id'])));
    }
}
