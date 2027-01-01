<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuoteStatus;
use App\Http\Controllers\Admin\Concerns\ListsLeadsByAssignee;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Services\Quote\QuotePdf;
use App\Services\Sales\FollowUp;
use App\Services\Sales\ReplyComposer;
use App\Support\Admin\ListQuery;
use App\Support\Admin\MailDiagnostics;
use App\Support\Csv;
use App\Support\Sales\CustomerTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 在线报价单：前台报价器生成，顾客提交询盘后进入跟进。查看、改状态、指派负责人、写跟进备注、导出 CSV、下载 PDF。
 * 负责人范围（我的 / 全部 / 未分配）和批量指派见 ListsLeadsByAssignee。
 */
class QuoteController extends AdminController
{
    use ListsLeadsByAssignee;

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Quote::class);

        $scope = $this->scope($request);
        $list = $this->filtered($request);
        // 状态标签的数量只算当前负责人范围，负责人标签的数量只算当前状态
        $counts = $this->scoped(Quote::query(), $scope)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $status = QuoteStatus::tryFrom((string) $request->query('status'));

        return view('admin.quotes.index', [
            'quotes' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'scope' => $scope,
            'defaultScope' => $this->defaultScope(),
            'counts' => ['all' => (int) $counts->sum(), ...collect(QuoteStatus::cases())->mapWithKeys(fn (QuoteStatus $s) => [$s->value => (int) $counts->get($s->value, 0)])->all()],
            'scopeCounts' => $this->scopeCounts(Quote::query()->when($status, fn (Builder $q) => $q->where('status', $status))),
            'assignees' => FollowUp::assignees(Quote::class),
        ]);
    }

    public function show(Quote $quote, ReplyComposer $composer, MailDiagnostics $diagnostics): View
    {
        $this->authorize('view', $quote);
        $admin = $this->admin();

        return view('admin.quotes.show', [
            'quote' => $quote->load(['product', 'user', 'assignee', 'notes.admin', 'orders']),
            'screen' => $quote->screen(),
            'assignees' => FollowUp::assignees(Quote::class),
            'records' => CustomerTimeline::linkFor($quote->user, $quote->email),
            // 「回复客户」卡片：顾客提交过询盘（有邮箱）、能编辑这张报价单的人才有
            'reply' => filled($quote->email) && $admin->can('update', $quote) ? [
                'templates' => $composer->templates($quote, $admin),
                'subject' => $composer->defaultSubject($quote),
                'delivers' => $diagnostics->mailer()['delivers'],
            ] : null,
        ]);
    }

    /**
     * 跟进：改状态、负责人，追加备注（都可以单独提交；状态留空表示不改）。旧的内部备注 admin_note 不再写入。
     */
    public function update(Request $request, Quote $quote, FollowUp $followUp): RedirectResponse
    {
        $this->authorize('update', $quote);

        $data = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::enum(QuoteStatus::class)->only(QuoteStatus::adminChoices())],
            'assigned_admin_id' => ['sometimes', 'nullable', 'integer', Rule::in(FollowUp::assignees(Quote::class)->modelKeys())],
            'note' => ['nullable', 'string', 'max:5000'],
        ], ['assigned_admin_id.in' => '只能指派给能查看报价单的启用管理员。'], ['status' => '状态', 'assigned_admin_id' => '负责人', 'note' => '备注']);

        $changes = $followUp->apply(
            $quote,
            $this->admin(),
            filled($data['status'] ?? null) ? QuoteStatus::from($data['status']) : null,
            array_key_exists('assigned_admin_id', $data) ? ($data['assigned_admin_id'] === null ? null : (int) $data['assigned_admin_id']) : false,
            $data['note'] ?? null,
        );

        return back()->with('success', $changes === [] ? '没有修改。' : '已保存：'.implode('、', $changes).'。');
    }

    /**
     * 列表里批量指派负责人（assignee = 管理员 id，none = 取消负责人）。
     */
    public function bulkAssign(Request $request, FollowUp $followUp): RedirectResponse
    {
        return $this->assignInBulk($request, $followUp, Quote::class, '报价单', '张');
    }

    public function pdf(Quote $quote, QuotePdf $pdf): Response
    {
        $this->authorize('view', $quote);

        return $pdf->response($quote, inline: true);
    }

    public function destroy(Quote $quote): RedirectResponse
    {
        $this->authorize('delete', $quote);

        $quote->delete();

        return redirect()->route('admin.quotes.index')->with('success', '报价单已删除，顾客的报价链接随之失效。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', Quote::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $count = Quote::query()->whereKey($ids)->delete();

        return redirect()->route('admin.quotes.index')->with('success', "已删除 {$count} 张报价单。");
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Quote::class);

        $query = $this->filtered($request)->query()
            ->withCount(['notes as follow_ups' => fn (Builder $q) => $q->where('type', QuoteNote::TYPE_NOTE)])
            ->addSelect(['latest_note' => QuoteNote::query()->select('body')->whereColumn('quote_id', 'quotes.id')
                ->where('type', QuoteNote::TYPE_NOTE)->latest('created_at')->latest('id')->limit(1)]);
        $countries = config('countries');
        $money = fn (?int $cents): string => number_format(($cents ?? 0) / 100, 2, '.', '');
        $numeric = ['cabinets', 'total', 'follow_ups'];

        return response()->streamDownload(function () use ($query, $countries, $money, $numeric): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['报价单号', '生成时间', '提交时间', '状态', '负责人', '跟进次数', '最后跟进时间', '箱体', '点间距', '箱体数量', '实际尺寸(m)', '分辨率', '合计', '币种', '姓名', '邮箱', '公司', 'WhatsApp/电话', '国家/地区', '留言', '最新备注', '报价链接'], escape: '');

            $query->chunk(500, function ($quotes) use ($out, $countries, $money, $numeric): void {
                foreach ($quotes as $quote) {
                    $s = $quote->summary;

                    Csv::write($out, [
                        'number' => $quote->number,
                        'created' => $quote->created_at?->format('Y-m-d H:i'),
                        'submitted' => $quote->submitted_at?->format('Y-m-d H:i'),
                        'status' => $quote->status->shortLabel(),
                        'assignee' => $quote->assignee?->name,
                        'follow_ups' => (int) $quote->follow_ups,
                        'activity' => $quote->last_activity_at?->format('Y-m-d H:i'),
                        'product' => $s['product_name'] ?? '',
                        'pitch' => isset($s['pixel_pitch']) ? 'P'.$s['pixel_pitch'] : '',
                        'cabinets' => $s['cabinets'] ?? '',
                        'size' => isset($s['actual_width']) ? ($s['actual_width'] / 1000).' x '.($s['actual_height'] / 1000) : '',
                        'resolution' => isset($s['resolution_w']) ? $s['resolution_w'].' x '.$s['resolution_h'] : '',
                        'total' => $money($quote->total),
                        'currency' => $quote->currency,
                        'name' => $quote->name,
                        'email' => $quote->email,
                        'company' => $quote->company,
                        'phone' => $quote->phone,
                        'country' => $quote->country ? ($countries[$quote->country] ?? $quote->country) : '',
                        'message' => $quote->message,
                        'note' => $quote->latest_note,
                        'link' => route('quotes.show', $quote),
                    ], $numeric);
                }
            });

            fclose($out);
        }, 'quotes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * 只生成、没提交询盘的报价单还不是线索（没有顾客的联系方式），不进「未分配」。
     *
     * @param  Builder<Quote>  $query
     * @return Builder<Quote>
     */
    private function leadsOnly(Builder $query): Builder
    {
        return $query->where('status', '!=', QuoteStatus::Generated);
    }

    private function filtered(Request $request): ListQuery
    {
        return ListQuery::for($this->scoped(Quote::query()->with('assignee'), $this->scope($request)), $request)
            ->search(['number', 'name', 'email', 'company', 'phone'])
            ->filter('status', fn (Builder $q, mixed $v) => QuoteStatus::tryFrom((string) $v) ? $q->where('status', $v) : null)
            ->sorts(['created' => 'created_at', 'submitted' => 'submitted_at', 'total' => 'total'], default: 'created', defaultDirection: 'desc');
    }
}
