<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContactMessage;
use App\Models\Order;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 客户留言（前台「联系我们」表单）：查看、标记已处理、删除。
 */
class ContactMessageController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ContactMessage::class);

        $list = ListQuery::for(ContactMessage::query(), $request)
            ->search(['name', 'email', 'message', 'order_number'])
            ->filter('status', fn (Builder $q, mixed $v) => match ($v) {
                'unhandled' => $q->unhandled(),
                'handled' => $q->handled(),
                default => null,
            })
            ->sorts(['created' => 'created_at', 'name' => 'name'], default: 'created', defaultDirection: 'desc');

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

    public function show(ContactMessage $contactMessage): View
    {
        $this->authorize('view', $contactMessage);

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
