<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\ProformaPdf;
use App\Services\OrderService;
use App\Support\Admin\ListQuery;
use App\Support\Admin\MailDiagnostics;
use App\Support\Csv;
use App\Support\Money;
use App\Support\Sales\CustomerTimeline;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 订单由网站结算流程创建，或者在后台开单（OrderFormController）；这里查看、登记收款、变更状态（发货、完成、退款、取消）和导出。
 */
class OrderController extends AdminController
{
    /**
     * 标签页 => [标题, 状态, 支付方式（null = 不限）]
     */
    private const TABS = [
        'all' => ['全部订单', null, null],
        'pending' => ['待付款', OrderStatus::Pending, null],
        'transfer' => ['待付款（转账）', OrderStatus::Pending, 'bank_transfer'],
        'production' => ['生产中', OrderStatus::InProduction, null],
        'paid' => ['待发货', OrderStatus::Paid, null],
        'shipped' => ['已发货', OrderStatus::Shipped, null],
        'completed' => ['已完成', OrderStatus::Completed, null],
    ];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Order::class);

        $counts = Order::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $tabs = [];
        foreach (self::TABS as $key => [$label, $status, $method]) {
            $tabs[$key] = [$label, match (true) {
                $method !== null => Order::query()->where('status', $status)->where('payment_method', $method)->count(),
                $status !== null => (int) ($counts[$status->value] ?? 0),
                default => (int) $counts->sum(),
            }];
        }

        $list = $this->filtered($request);
        $tabStatus = self::TABS[$this->tab($request)][1];

        return view('admin.orders.index', [
            'orders' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'tabs' => $tabs,
            'countries' => config('countries'),
            // 「付款截止」只在可能有待付款订单的标签里显示
            'showDeadline' => $tabStatus === null || $tabStatus === OrderStatus::Pending,
        ]);
    }

    /**
     * 按当前列表的筛选导出 CSV（金额按元输出，带 UTF-8 BOM 方便 Excel 打开）。
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Order::class);

        $query = $this->filtered($request)->query()->with('items');
        $countries = config('countries');
        $money = fn (?int $cents): string => number_format(($cents ?? 0) / 100, 2, '.', '');
        $numeric = ['subtotal', 'discount', 'shipping', 'tax', 'total'];

        return response()->streamDownload(function () use ($query, $countries, $money, $numeric): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['订单号', '下单时间', '付款时间', '状态', '邮箱', '收货人', '国家/地区', '州/省', '城市', '邮编', '地址', '电话', '商品明细', '商品小计', '优惠', '优惠码', '运费', '税费', '合计', '币种', '支付方式', '配送方式', '物流单号'], escape: '');

            // 订单多时分批读取，不把全部订单一次载入内存
            $query->chunk(500, function ($orders) use ($out, $countries, $money, $numeric): void {
                foreach ($orders as $order) {
                    $address = $order->shipping_address ?? [];
                    $country = $address['country_code'] ?? null;

                    Csv::write($out, [
                        'number' => $order->number,
                        'created' => $order->created_at?->format('Y-m-d H:i'),
                        'paid' => $order->paid_at?->format('Y-m-d H:i'),
                        'status' => $order->statusLabel(),
                        'email' => $order->email,
                        'name' => trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')),
                        'country' => $country ? ($countries[$country] ?? $country) : '',
                        'state' => $address['state'] ?? '',
                        'city' => $address['city'] ?? '',
                        'postal_code' => $address['postal_code'] ?? '',
                        'address' => implode(' ', array_filter([$address['company'] ?? null, $address['line1'] ?? null, $address['line2'] ?? null])),
                        'phone' => $address['phone'] ?? '',
                        'items' => $order->items->map(fn ($item) => $item->name.($item->variant_name ? " ({$item->variant_name})" : '')." × {$item->quantity}")->implode(' | '),
                        'subtotal' => $money($order->subtotal),
                        'discount' => $money($order->discount_total),
                        'coupon' => $order->coupon_code,
                        'shipping' => $money($order->shipping_total),
                        'tax' => $money($order->tax_total),
                        'total' => $money($order->total),
                        'currency' => $order->currency,
                        'payment' => $order->payment_method ? OrderService::gatewayName($order->payment_method) : '',
                        'shipping_method' => $order->shipping_method_name,
                        'tracking' => $order->tracking_number,
                    ], $numeric);
                }
            });

            fclose($out);
        }, 'orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Order $order, ProformaPdf $proforma, MailDiagnostics $diagnostics): View
    {
        $this->authorize('view', $order);

        $order->load(['items', 'history.admin', 'user', 'payments.admin', 'quote', 'createdByAdmin']);

        return view('admin.orders.show', [
            'order' => $order,
            'records' => CustomerTimeline::linkFor($order->user, $order->email),
            // 「形式发票（PI）」卡片：下载给能看订单的人；发给客户给业务员（sendProforma），发信服务器没配好时只能下载
            'proforma' => [
                'number' => $proforma->number($order),
                'canSend' => $this->admin()->can('sendProforma', $order),
                'delivers' => $diagnostics->mailer()['delivers'],
                'mail' => $proforma->coverMail($order),
            ],
        ]);
    }

    public function ship(Request $request, Order $order, OrderService $orders, MailDiagnostics $diagnostics): RedirectResponse
    {
        $this->authorize('ship', $order);

        $data = $request->validateWithBag('ship', [
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'tracking_url' => ['nullable', 'url:http,https', 'max:500'],
        ], [], ['tracking_number' => '物流单号', 'tracking_url' => '物流查询链接']);

        return $this->change($order, OrderStatus::Shipped, fn () => $orders->ship(
            $order,
            $data['tracking_number'] ?? null,
            $data['tracking_url'] ?? null,
            $this->admin(),
        ), '订单已标记为已发货。'.$diagnostics->customerMailNote('发货邮件'));
    }

    public function complete(Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('complete', $order);

        return $this->change($order, OrderStatus::Completed, fn () => $orders->complete($order, $this->admin()), '订单已完成。');
    }

    public function refund(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('refund', $order);

        $data = $request->validateWithBag('refund', ['note' => ['nullable', 'string', 'max:1000']], [], ['note' => '备注']);

        return $this->change($order, OrderStatus::Refunded, fn () => $orders->refund($order, $data['note'] ?? null, $this->admin()), '已记录退款。');
    }

    /**
     * 银行转账到账：把订单改成已付款，顾客收到订单确认邮件。
     */
    public function confirmPayment(Request $request, Order $order, OrderService $orders, MailDiagnostics $diagnostics): RedirectResponse
    {
        $this->authorize('confirmPayment', $order);

        $data = $request->validateWithBag('confirmPayment', [
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['reference' => '银行水单号', 'note' => '备注']);

        $back = redirect()->route('admin.orders.show', $order);

        try {
            $orders->confirmManualPayment($order, $data['reference'] ?? null, $data['note'] ?? null, $this->admin());
        } catch (InvalidArgumentException) {
            return $back->with('error', '只能确认还在待付款的银行转账订单。订单可能已经付款、过期取消，或者顾客改用了其他支付方式，请刷新页面查看。');
        }

        return $back->with('success', '已确认收款，订单已变为已付款。'.$diagnostics->customerMailNote('付款确认邮件'));
    }

    /**
     * 登记一笔到账的银行转账（订金、尾款或其中一部分）。订金到账变「生产中」，全部付清变「已付款」。
     */
    public function recordPayment(Request $request, Order $order, OrderService $orders, MailDiagnostics $diagnostics): RedirectResponse
    {
        $this->authorize('recordPayment', $order);

        $back = redirect()->route('admin.orders.show', $order);

        if (! $order->takesManualPayments()) {
            return $back->with('error', '这笔订单现在不能登记收款：已经付清、已取消或已发货。请刷新页面查看。');
        }

        $due = $order->balanceDue();
        $data = $request->validateWithBag('recordPayment', [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.number_format($due / 100, 2, '.', '')],
            'received_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.self::latestReceivedDate()],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.decimal' => '收款金额最多两位小数。',
            'amount.min' => '收款金额要大于 0。',
            'amount.max' => '收款金额不能超过待收的 '.Money::format($due).'。',
            'received_at.before_or_equal' => '到账日期不能晚于今天。',
        ], ['amount' => '收款金额', 'received_at' => '到账日期', 'reference' => '银行水单号', 'note' => '备注']);

        $amount = (int) Money::toCents($data['amount']);
        $was = $order->status;

        try {
            $orders->recordManualPayment($order, $amount, Carbon::createFromFormat('!Y-m-d', $data['received_at']), $data['reference'] ?? null, $data['note'] ?? null, $this->admin());
        } catch (InvalidArgumentException) {
            return $back->with('error', '订单的收款情况刚刚有变化，请刷新页面后再登记。');
        }

        $order->refresh();
        $received = '已登记收款 '.Money::format($amount).'。';

        return $back->with('success', $received.match (true) {
            $order->status === OrderStatus::Paid => '订单已全部付清，变为「已付款」，可以发货了；'.$diagnostics->customerMailNote('付款确认邮件'),
            $was === OrderStatus::Pending && $order->status === OrderStatus::InProduction => '订金已付清，订单变为「生产中」，'.$diagnostics->customerMailNote('订金到账邮件'),
            $order->depositDue() > 0 => '订金还差 '.Money::format($order->depositDue()).'，订单仍是「待付款」。',
            $order->status === OrderStatus::InProduction => '尾款还差 '.Money::format($order->balanceDue()).'，付清后才能发货。',
            default => '还差 '.Money::format($order->balanceDue()).'，订单仍是「待付款」；收到过钱的订单不会自动取消。',
        });
    }

    /**
     * 登记收款时可选的最晚到账日期。日期按服务器时间（UTC）算，多留一天，北京时间早上登记当天的款也不会报错。
     */
    public static function latestReceivedDate(): string
    {
        return now()->addDay()->toDateString();
    }

    public function cancel(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('cancel', $order);

        $data = $request->validateWithBag('cancel', ['note' => ['nullable', 'string', 'max:1000']], [], ['note' => '备注']);

        return $this->change($order, OrderStatus::Canceled, fn () => $orders->cancel($order, $data['note'] ?? null, $this->admin()), '订单已取消，商品已退回库存。');
    }

    /**
     * 列表和导出共用的筛选：标签页、搜索、状态多选、排序。
     *
     * @return ListQuery<Order>
     */
    private function filtered(Request $request): ListQuery
    {
        [, $status, $method] = self::TABS[$this->tab($request)];
        $query = Order::query();

        if ($status) {
            $query->where('status', $status);
        }

        if ($method) {
            $query->where('payment_method', $method);
        }

        return ListQuery::for($query, $request)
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
    }

    private function tab(Request $request): string
    {
        return array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'all';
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
