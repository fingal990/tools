<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\Admin\ListQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * 订单只由结算流程创建，后台只能查看和变更状态（发货、完成、退款、取消）。
 */
class OrderController extends AdminController
{
    /**
     * 标签页 => [标题, 状态]
     */
    private const TABS = [
        'all' => ['全部订单', null],
        'pending' => ['待付款', OrderStatus::Pending],
        'paid' => ['待发货', OrderStatus::Paid],
        'shipped' => ['已发货', OrderStatus::Shipped],
        'completed' => ['已完成', OrderStatus::Completed],
    ];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Order::class);

        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'all';
        $counts = Order::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $tabs = [];
        foreach (self::TABS as $key => [$label, $status]) {
            $tabs[$key] = [$label, $status ? (int) ($counts[$status->value] ?? 0) : (int) $counts->sum()];
        }

        $query = Order::query();

        if ($status = self::TABS[$tab][1]) {
            $query->where('status', $status);
        }

        $list = ListQuery::for($query, $request)
            ->search(function (Builder $query, string $term): void {
                $number = ltrim($term, '#');
                $query->where(fn (Builder $q) => $q->where('number', $number)
                    ->orWhere('number', 'like', addcslashes($number, '%_\\').'%')
                    ->orWhere('email', 'like', '%'.addcslashes($term, '%_\\').'%'));
            })
            ->filter('status', function (Builder $query, mixed $value): void {
                $statuses = array_filter((array) $value, fn ($s) => OrderStatus::tryFrom((string) $s) !== null);
                $statuses !== [] && $query->whereIn('status', $statuses);
            })
            ->sorts(['created' => 'id', 'total' => 'total'], default: 'created', defaultDirection: 'desc');

        return view('admin.orders.index', [
            'orders' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'tabs' => $tabs,
            'countries' => config('countries'),
        ]);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load(['items', 'history.admin', 'user']);

        return view('admin.orders.show', ['order' => $order]);
    }

    public function ship(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('fulfill', $order);

        $data = $request->validateWithBag('ship', [
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'tracking_url' => ['nullable', 'url:http,https', 'max:500'],
        ], [], ['tracking_number' => '物流单号', 'tracking_url' => '物流查询链接']);

        return $this->change($order, OrderStatus::Shipped, fn () => $orders->ship(
            $order,
            $data['tracking_number'] ?? null,
            $data['tracking_url'] ?? null,
            $this->admin(),
        ), '订单已标记为已发货，已给顾客发送发货邮件。');
    }

    public function complete(Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('fulfill', $order);

        return $this->change($order, OrderStatus::Completed, fn () => $orders->complete($order, $this->admin()), '订单已完成。');
    }

    public function refund(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('manage', $order);

        $data = $request->validateWithBag('refund', ['note' => ['nullable', 'string', 'max:1000']], [], ['note' => '备注']);

        return $this->change($order, OrderStatus::Refunded, fn () => $orders->refund($order, $data['note'] ?? null, $this->admin()), '已记录退款。');
    }

    public function cancel(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('manage', $order);

        $data = $request->validateWithBag('cancel', ['note' => ['nullable', 'string', 'max:1000']], [], ['note' => '备注']);

        return $this->change($order, OrderStatus::Canceled, fn () => $orders->cancel($order, $data['note'] ?? null, $this->admin()), '订单已取消，商品已退回库存。');
    }

    /**
     * 执行状态变更；状态在此期间被别人改过时提示刷新。
     */
    private function change(Order $order, OrderStatus $to, Closure $change, string $message): RedirectResponse
    {
        $back = redirect()->route('admin.orders.show', $order);

        if (! $order->status->canChangeTo($to)) {
            return $back->with('error', '订单状态已变化，请刷新页面后再操作。');
        }

        try {
            $change();
        } catch (InvalidArgumentException) {
            return $back->with('error', '订单状态已变化，请刷新页面后再操作。');
        }

        return $back->with('success', $message);
    }

    /**
     * 列表筛选用的状态选项。
     *
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => $s->getLabel()])->all();
    }
}
