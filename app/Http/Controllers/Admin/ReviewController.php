<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStatus;
use App\Models\ProductReview;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 商品评价审核。顾客提交的评价默认待审核，通过后才在前台显示；商品评分由 ProductReview 模型事件重新计算。
 */
class ReviewController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ProductReview::class);

        $status = (string) $request->query('status', ReviewStatus::Pending->value);
        $counts = ProductReview::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $query = ProductReview::query()->with('product');

        if ($status !== 'all' && ReviewStatus::tryFrom($status)) {
            $query->where('status', $status);
        }

        $list = ListQuery::for($query, $request)
            ->search(function (Builder $q, string $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('body', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('author_name', 'like', $like)
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', $like)->orWhere('name_zh', 'like', $like)));
            })
            ->filter('rating', fn (Builder $q, mixed $v) => $q->where('rating', (int) $v))
            ->sorts(['created' => 'created_at', 'rating' => 'rating'], default: 'created', defaultDirection: 'desc');

        $tabs = ['pending' => ['待审核', (int) ($counts[ReviewStatus::Pending->value] ?? 0)]];
        $tabs['approved'] = ['已通过', (int) ($counts[ReviewStatus::Approved->value] ?? 0)];
        $tabs['rejected'] = ['已拒绝', (int) ($counts[ReviewStatus::Rejected->value] ?? 0)];
        $tabs['all'] = ['全部', (int) $counts->sum()];

        return view('admin.reviews.index', [
            'reviews' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'tabs' => $tabs,
        ]);
    }

    public function approve(ProductReview $review): RedirectResponse
    {
        return $this->setStatus([$review->id], ReviewStatus::Approved);
    }

    public function reject(ProductReview $review): RedirectResponse
    {
        return $this->setStatus([$review->id], ReviewStatus::Rejected);
    }

    public function destroy(ProductReview $review): RedirectResponse
    {
        $this->authorize('delete', $review);

        $review->delete();

        return back()->with('success', '评价已删除。');
    }

    public function bulk(Request $request, string $action): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        return match ($action) {
            'approve' => $this->setStatus($ids, ReviewStatus::Approved),
            'reject' => $this->setStatus($ids, ReviewStatus::Rejected),
            'delete' => $this->bulkDelete($ids),
            default => abort(404),
        };
    }

    /**
     * 逐条保存，让模型事件重新计算每个商品的评分。
     *
     * @param  list<int>  $ids
     */
    private function setStatus(array $ids, ReviewStatus $status): RedirectResponse
    {
        $this->authorize('moderate', ProductReview::class);

        $reviews = ProductReview::query()->whereKey($ids)->where('status', '!=', $status)->get();
        $reviews->each(fn (ProductReview $review) => $review->update(['status' => $status]));

        $label = $status === ReviewStatus::Approved ? '通过' : '拒绝';

        return back()->with('success', "已{$label} {$reviews->count()} 条评价。");
    }

    /**
     * @param  list<int>  $ids
     */
    private function bulkDelete(array $ids): RedirectResponse
    {
        $this->authorize('deleteAny', ProductReview::class);

        $reviews = ProductReview::query()->whereKey($ids)->get();
        $reviews->each->delete();

        return back()->with('success', "已删除 {$reviews->count()} 条评价。");
    }
}
