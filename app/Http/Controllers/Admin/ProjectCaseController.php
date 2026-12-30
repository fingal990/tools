<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\TogglesFields;
use App\Http\Requests\Admin\ProjectCaseRequest;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * 工程案例：前台 /projects 栏目，首页显示推荐案例。
 */
class ProjectCaseController extends AdminController
{
    use TogglesFields;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', ProjectCase::class);

        $list = ListQuery::for(ProjectCase::query()->withCount('products'), $request)
            ->search(['title', 'title_zh', 'location', 'application', 'screen_spec'])
            ->filter('application', fn (Builder $q, mixed $v) => $q->where('application', (string) $v))
            ->sorts(['sort' => 'sort_order', 'year' => 'year', 'title' => 'title', 'updated' => 'updated_at'], default: 'sort');

        return view('admin.project-cases.index', [
            'cases' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'applications' => ProjectCase::query()->whereNotNull('application')->distinct()->orderBy('application')->pluck('application'),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', ProjectCase::class);

        return $this->form(new ProjectCase(['is_active' => true, 'images' => []]));
    }

    public function store(ProjectCaseRequest $request): RedirectResponse
    {
        $case = DB::transaction(function () use ($request): ProjectCase {
            $case = ProjectCase::query()->create($request->caseData());
            $case->products()->sync($request->productSync());

            return $case;
        });

        return redirect()->route('admin.project-cases.edit', $case)->with('success', '工程案例已添加。');
    }

    public function edit(ProjectCase $projectCase): View
    {
        $this->authorize('view', $projectCase);

        return $this->form($projectCase->load('products'));
    }

    public function update(ProjectCaseRequest $request, ProjectCase $projectCase): RedirectResponse
    {
        DB::transaction(function () use ($request, $projectCase): void {
            $projectCase->update($request->caseData());
            $projectCase->products()->sync($request->productSync());
        });

        return redirect()->route('admin.project-cases.edit', $projectCase)->with('success', '工程案例已保存。');
    }

    public function toggle(Request $request, ProjectCase $projectCase): JsonResponse
    {
        $this->authorize('update', $projectCase);

        return $this->toggleField($request, $projectCase, ['is_active', 'is_featured']);
    }

    public function destroy(ProjectCase $projectCase): RedirectResponse
    {
        $this->authorize('delete', $projectCase);

        $projectCase->delete();

        return redirect()->route('admin.project-cases.index')->with('success', '工程案例已删除。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', ProjectCase::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $count = ProjectCase::query()->whereKey($ids)->delete();

        return redirect()->route('admin.project-cases.index')->with('success', "已删除 {$count} 个工程案例。");
    }

    /**
     * 相关商品的选项：上架中的商品，加上已经关联、但现在下架的商品（不然保存时会被悄悄去掉）。
     */
    private function form(ProjectCase $case): View
    {
        $linked = $case->exists ? $case->products->pluck('id')->all() : [];
        $products = Product::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $linked))
            ->orderBy('name')
            ->get(['id', 'name', 'name_zh', 'sku', 'is_active']);

        return view('admin.project-cases.form', [
            'case' => $case,
            'productOptions' => $products->mapWithKeys(fn (Product $p) => [
                $p->id => ($p->name_zh ?: $p->name).($p->sku ? "（{$p->sku}）" : '').($p->is_active ? '' : ' · 已下架'),
            ])->all(),
            'linkedProducts' => $linked,
        ]);
    }
}
