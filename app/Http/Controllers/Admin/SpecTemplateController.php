<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\SpecTemplateRequest;
use App\Models\Category;
use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use App\Services\Catalog\ProductTemplateSwitcher;
use App\Support\Admin\HasManySync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 参数模板（商品目录 → 参数模板）。权限和分类共用。
 */
class SpecTemplateController extends AdminController
{
    public function index(): View
    {
        $this->authorize('viewAny', SpecTemplate::class);

        $templates = SpecTemplate::query()
            ->withCount(['fields', 'products'])
            ->with(['categories' => fn ($q) => $q->orderBy('sort_order')->orderBy('name')->select(['id', 'name', 'name_zh', 'spec_template_id'])])
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return view('admin.spec-templates.index', [
            'templates' => $templates,
            'unassigned' => Category::query()->whereNull('spec_template_id')->whereNull('parent_id')->count(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', SpecTemplate::class);

        return $this->form(new SpecTemplate(['uses_led_specs' => false, 'uses_quote_components' => false]));
    }

    public function store(SpecTemplateRequest $request): RedirectResponse
    {
        $template = DB::transaction(function () use ($request): SpecTemplate {
            $template = SpecTemplate::query()->create($request->templateData());
            HasManySync::sync($template->fields(), $request->fieldRows());

            return $template;
        });

        return redirect()->route('admin.spec-templates.edit', $template)->with('success', '参数模板已创建。');
    }

    public function edit(SpecTemplate $specTemplate): View
    {
        $this->authorize('view', $specTemplate);

        return $this->form($specTemplate->load('fields'));
    }

    public function update(SpecTemplateRequest $request, SpecTemplate $specTemplate, ProductTemplateSwitcher $switcher): RedirectResponse
    {
        $cleared = $request->impactLines();

        DB::transaction(function () use ($request, $specTemplate, $switcher): void {
            $specTemplate->update($request->templateData());
            HasManySync::sync($specTemplate->fields(), $request->fieldRows());

            $switcher->clean($specTemplate->products()->pluck('id')->map(fn ($id) => (int) $id)->all(), $specTemplate->fresh());
        });

        return redirect()->route('admin.spec-templates.edit', $specTemplate)
            ->with('success', $cleared === [] ? '参数模板已保存。' : '参数模板已保存，已清除：'.implode('、', $cleared).'。');
    }

    public function destroy(SpecTemplate $specTemplate): RedirectResponse
    {
        $this->authorize('delete', $specTemplate);

        $specTemplate->delete();

        return redirect()->route('admin.spec-templates.index')->with('success', "参数模板「{$specTemplate->name}」已删除。");
    }

    private function form(SpecTemplate $template): View
    {
        $rows = $template->exists
            ? $template->fields->map(fn (SpecTemplateField $f) => [
                'id' => $f->id,
                'group' => $f->group,
                'label' => $f->label,
                'label_zh' => $f->label_zh,
                'type' => $f->type,
                'unit' => $f->unit,
                'options' => implode("\n", $f->optionList()),
                'placeholder' => $f->placeholder,
                'show_in_compare' => $f->show_in_compare,
                'is_filterable' => $f->is_filterable,
                'values_count' => $f->values()->count(),
            ])->all()
            : [];

        // 校验失败返回时用提交的内容（勾选框统一成布尔值）
        $old = old('fields');
        if (is_array($old)) {
            $counts = collect($rows)->pluck('values_count', 'id');
            $rows = array_map(fn (array $row) => [
                ...$row,
                'show_in_compare' => filter_var($row['show_in_compare'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'is_filterable' => filter_var($row['is_filterable'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'values_count' => $counts->get($row['id'] ?? null, 0),
            ], array_values($old));
        }

        return view('admin.spec-templates.form', [
            'template' => $template,
            'fieldRows' => $rows,
            'productCount' => $template->exists ? $template->products()->count() : 0,
            'categories' => $template->exists ? $template->categories()->orderBy('name')->get(['id', 'name', 'name_zh']) : collect(),
            'groups' => SpecTemplateField::query()->whereNotNull('group')->distinct()->orderBy('group')->pluck('group')->all(),
        ]);
    }
}
