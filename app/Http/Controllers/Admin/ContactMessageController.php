<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContactMessage;
use App\Models\Order;
use App\Support\Admin\ListQuery;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 客户留言与询盘（联系我们页、商品页询盘、悬浮客服邮件）：查看、标记已处理、删除、导出。
 */
class ContactMessageController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ContactMessage::class);

        $list = $this->filtered($request);

        return view('admin.contact-messages.index', [
            'messages' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'counts' => [
                'all' => ContactMessage::query()->count(),
                'unhandled' => ContactMessage::query()->unhandled()->count(),
                'handled' => ContactMessage::query()->handled()->count(),
            ],
        ]);
    }

    /**
     * 按当前筛选导出 CSV（Excel 可直接打开）。
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', ContactMessage::class);

        $query = $this->filtered($request)->query()->with('product');
        $countries = config('countries');

        return response()->streamDownload(function () use ($query, $countries): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['提交时间', '来源', '状态', '姓名', '邮箱', '公司', 'WhatsApp/电话', '国家/地区', '询问商品', '订单号', '留言'], escape: '');

            $query->chunk(500, function ($messages) use ($out, $countries): void {
                foreach ($messages as $message) {
                    Csv::write($out, [
                        $message->created_at?->format('Y-m-d H:i'),
                        $message->sourceLabel(),
                        $message->isHandled() ? '已处理' : '未处理',
                        $message->name,
                        $message->email,
                        $message->company,
                        $message->phone,
                        $message->country ? ($countries[$message->country] ?? $message->country) : '',
                        $message->product ? $message->product->name.($message->product->sku ? " ({$message->product->sku})" : '') : '',
                        $message->order_number,
                        $message->message,
                    ]);
                }
            });

            fclose($out);
        }, 'inquiries-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(ContactMessage $contactMessage): View
    {
        $this->authorize('view', $contactMessage);
        $contactMessage->load('product');

        $order = $this->matchingOrder($contactMessage);

        return view('admin.contact-messages.show', [
            'contactMessage' => $contactMessage,
            'order' => $order && $this->admin()->can('view', $order) ? $order : null,
        ]);
    }

    /**
     * 标记为已处理或改回未处理。
     */
    public function update(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $this->authorize('update', $contactMessage);

        $handled = $request->validate(['handled' => ['required', 'boolean']])['handled'];
        $contactMessage->update(['handled_at' => $request->boolean('handled') ? now() : null]);

        return back()->with('success', $handled ? '已标记为已处理。' : '已改回未处理。');
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $this->authorize('delete', $contactMessage);

        $contactMessage->delete();

        return redirect()->route('admin.contact-messages.index')->with('success', '留言已删除。');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->authorize('deleteAny', ContactMessage::class);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        $count = ContactMessage::query()->whereKey($ids)->delete();

        return redirect()->route('admin.contact-messages.index')->with('success', "已删除 {$count} 条留言。");
    }

    private function filtered(Request $request): ListQuery
    {
        return ListQuery::for(ContactMessage::query()->with('product'), $request)
            ->search(['name', 'email', 'company', 'phone', 'message', 'order_number'])
            ->filter('status', fn (Builder $q, mixed $v) => match ($v) {
                'unhandled' => $q->unhandled(),
                'handled' => $q->handled(),
                default => null,
            })
            ->filter('source', fn (Builder $q, mixed $v) => array_key_exists((string) $v, ContactMessage::SOURCES) ? $q->where('source', $v) : null)
            ->sorts(['created' => 'created_at', 'name' => 'name'], default: 'created', defaultDirection: 'desc');
    }

    /**
     * 顾客填的订单号（可能带 #）对应的订单，并且邮箱一致时才算匹配。
     */
    private function matchingOrder(ContactMessage $message): ?Order
    {
        $number = ltrim(trim((string) $message->order_number), '#');

        if ($number === '' || ! ctype_digit($number)) {
            return null;
        }

        return Order::query()->where('number', $number)->whereRaw('lower(email) = ?', [mb_strtolower($message->email)])->first();
    }
}
