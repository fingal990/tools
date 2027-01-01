<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\OrderRequest;
use App\Mail\AdminOrderCreated;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quote;
use App\Models\User;
use App\Services\Checkout\CheckoutService;
use App\Services\Orders\OrderDraft;
use App\Services\Orders\OrderFactory;
use App\Support\Admin\MailDiagnostics;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * 后台开单：按谈好的价格新建订单（或从报价单生成），没收过钱之前可以修改。权限「后台开单」orders.create。
 * 订单只走银行转账，由业务员在订单详情里登记订金和尾款。
 */
class OrderFormController extends AdminController
{
    private const SEARCH_LIMIT = 20;

    /**
     * 新建订单；?quote=ID 从报价单生成（这张报价单已经有没取消的订单时，直接打开那张订单）。
     */
    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('create', Order::class);

        $quote = null;

        if ($request->filled('quote')) {
            $quote = Quote::query()->with('user')->findOrFail((int) $request->query('quote'));
            $this->authorize('view', $quote);

            if ($existing = $quote->activeOrder()) {
                return redirect()->route('admin.orders.show', $existing)
                    ->with('info', "报价单 {$quote->number} 已经生成了订单 #{$existing->number}，这里就是那张订单。");
            }
        }

        return $this->form(new Order, $quote ? OrderDraft::fromQuote($quote) : OrderDraft::blank(), $quote);
    }

    public function store(OrderRequest $request, OrderFactory $factory): RedirectResponse
    {
        $order = $factory->createFromAdmin($request->orderData(), $this->admin());

        $message = "订单 #{$order->number} 已创建，状态是「{$order->statusLabel()}」。";

        if ($order->user?->wasRecentlyCreated) {
            $message .= "已为 {$order->email} 新建了客户账号（没有发邮件）；顾客在网站用这个邮箱点「忘记密码」设置密码后，就能在「我的订单」里看到这张订单。";
        }

        if ($order->quote_id !== null) {
            $message .= '报价单已改为「已成交」。';
        }

        return redirect()->route('admin.orders.show', $order)->with('success', $message.$this->notify($request, $order));
    }

    /**
     * 收过钱、网站结账的订单不能修改：打开订单详情。
     */
    public function edit(Order $order): View|RedirectResponse
    {
        $this->authorize('create', Order::class);

        if (! $order->isEditableByStaff()) {
            return redirect()->route('admin.orders.show', $order)->with('error', $order->source === Order::SOURCE_ADMIN
                ? '这张订单已经收到付款或不再是待付款，不能再修改。'
                : '网站结账的订单不能在后台修改明细和金额。');
        }

        $order->load(['items', 'user', 'quote']);

        return $this->form($order, OrderDraft::fromOrder($order), $order->quote);
    }

    public function update(OrderRequest $request, Order $order, OrderFactory $factory): RedirectResponse
    {
        try {
            $factory->updateFromAdmin($order, $request->orderData(), $this->admin());
        } catch (InvalidArgumentException) {
            return redirect()->route('admin.orders.show', $order)->with('error', '订单刚刚收到付款或状态有变化，修改没有保存。请刷新页面查看。');
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', "订单 #{$order->number} 已保存，金额和库存已按新的明细重新计算。".$this->notify($request, $order));
    }

    /**
     * 「商品明细」的搜索：按名称、中文名、SKU 或规格 SKU 找商品，有规格的商品每个规格一条。
     */
    public function products(Request $request): JsonResponse
    {
        $this->authorize('create', Order::class);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $matches = fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('name_zh', 'like', $like)->orWhere('sku', 'like', $like);

        $products = Product::query()
            ->where(fn (Builder $q) => $matches($q)->orWhereHas('variants', fn (Builder $v) => $v->where(fn (Builder $w) => $w->where('sku', 'like', $like)->orWhere('name', 'like', $like))))
            ->with(['variants' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'priceTiers'])
            ->orderByDesc('is_active')->orderBy('name')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        $needle = mb_strtolower($term);
        $results = [];

        foreach ($products as $product) {
            if ($product->variants->isEmpty()) {
                $results[] = $this->searchResult($product);

                continue;
            }

            // 商品本身匹配时列出全部规格，否则只列匹配的规格
            $productMatches = collect([$product->name, $product->name_zh, $product->sku])->contains(fn ($v) => $v !== null && str_contains(mb_strtolower($v), $needle));

            foreach ($product->variants as $variant) {
                if ($productMatches || str_contains(mb_strtolower((string) $variant->sku), $needle) || str_contains(mb_strtolower($variant->name), $needle)) {
                    $results[] = $this->searchResult($product, $variant);
                }
            }
        }

        return response()->json(['results' => array_slice($results, 0, self::SEARCH_LIMIT)]);
    }

    /**
     * 「客户」的搜索：按姓名、邮箱、公司、电话找客户账号，带默认收货地址，选中后填进表单。
     */
    public function customers(Request $request): JsonResponse
    {
        $this->authorize('create', Order::class);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $customers = User::query()
            ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)->orWhere('phone', 'like', $like))
            ->with(['addresses' => fn ($q) => $q->orderByDesc('is_default')->oldest('id')])
            ->orderBy('name')
            ->limit(10)
            ->get();

        return response()->json(['results' => $customers->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'company' => (string) $user->company,
            'phone' => (string) $user->phone,
            'country_code' => (string) $user->country_code,
            'address' => ($address = $user->addresses->first())
                ? array_map(fn ($value) => (string) $value, $address->only(CheckoutService::ADDRESS_FIELDS))
                : null,
        ])->values()]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function form(Order $order, array $state, ?Quote $quote): View
    {
        $old = session()->getOldInput();

        if ($old !== []) {
            $state = OrderDraft::withOld($state, $old, $order->exists ? OrderDraft::reserved($order) : []);
        }

        return view('admin.orders.form', [
            'order' => $order,
            'quote' => $quote,
            'state' => $state,
            'countries' => config('countries'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function searchResult(Product $product, ?ProductVariant $variant = null): array
    {
        $line = OrderDraft::productLine($product, $variant);

        return [
            ...$line,
            'label' => ($product->name_zh ?: $product->name).($variant ? ' · '.$variant->name : ''),
            'price_label' => Money::format($product->unitPriceFor(1, $variant)),
        ];
    }

    /**
     * 勾了「发送订单邮件给客户」时排队发出，返回加在提示后面的一句话。
     */
    private function notify(OrderRequest $request, Order $order): string
    {
        if (! $request->boolean('notify_customer')) {
            return '';
        }

        Mail::to($order->email)->queue(new AdminOrderCreated($order->fresh(['items'])));

        return app(MailDiagnostics::class)->mailer()['delivers']
            ? "订单邮件会发到 {$order->email}。"
            : '发信服务器还没配好，订单邮件没有发出。';
    }
}
