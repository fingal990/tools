<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Services\Quote\QuotePdf;
use App\Support\Admin\ListQuery;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 在线报价单：前台报价器生成，顾客提交询盘后进入跟进。查看、改状态和备注、导出 CSV、下载 PDF。
 */
class QuoteController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Quote::class);

        $counts = ['all' => Quote::query()->count()];

        foreach (QuoteStatus::cases() as $status) {
            $counts[$status->value] = Quote::query()->where('status', $status)->count();
        }

        $list = $this->filtered($request);

        return view('admin.quotes.index', [
            'quotes' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'counts' => $counts,
        ]);
    }

    public function show(Quote $quote): View
    {
        $this->authorize('view', $quote);

        return view('admin.quotes.show', [
            'quote' => $quote->load(['product', 'user']),
            'screen' => $quote->screen(),
        ]);
    }

    public function update(Request $request, Quote $quote): RedirectResponse
    {
        $this->authorize('update', $quote);

        $data = $request->validate([
            'status' => ['required', Rule::enum(QuoteStatus::class)],
            'admin_note' => ['nullable', 'string', 'max:5000'],
        ], [], ['status' => '状态', 'admin_note' => '内部备注']);

        $quote->update(['status' => $data['status'], 'admin_note' => $data['admin_note'] ?? null]);

        return back()->with('success', '报价单已更新。');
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

        $query = $this->filtered($request)->query();
        $countries = config('countries');
        $money = fn (?int $cents): string => number_format(($cents ?? 0) / 100, 2, '.', '');
        $numeric = ['cabinets', 'total'];

        return response()->streamDownload(function () use ($query, $countries, $money, $numeric): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['报价单号', '生成时间', '提交时间', '状态', '箱体', '点间距', '箱体数量', '实际尺寸(m)', '分辨率', '合计', '币种', '姓名', '邮箱', '公司', 'WhatsApp/电话', '国家/地区', '留言', '内部备注', '报价链接'], escape: '');

            $query->chunk(500, function ($quotes) use ($out, $countries, $money, $numeric): void {
                foreach ($quotes as $quote) {
                    $s = $quote->summary;

                    Csv::write($out, [
                        'number' => $quote->number,
                        'created' => $quote->created_at?->format('Y-m-d H:i'),
                        'submitted' => $quote->submitted_at?->format('Y-m-d H:i'),
                        'status' => $quote->status->shortLabel(),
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
                        'note' => $quote->admin_note,
                        'link' => route('quotes.show', $quote),
                    ], $numeric);
                }
            });

            fclose($out);
        }, 'quotes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request): ListQuery
    {
        return ListQuery::for(Quote::query(), $request)
            ->search(['number', 'name', 'email', 'company', 'phone'])
            ->filter('status', fn (Builder $q, mixed $v) => QuoteStatus::tryFrom((string) $v) ? $q->where('status', $v) : null)
            ->sorts(['created' => 'created_at', 'submitted' => 'submitted_at', 'total' => 'total'], default: 'created', defaultDirection: 'desc');
    }
}
