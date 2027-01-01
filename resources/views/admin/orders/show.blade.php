@use('App\Enums\OrderStatus')
@use('App\Services\OrderService')
@use('App\Support\Money')
@php
    $admin = auth('admin')->user();
    $canShip = $order->status->canChangeTo(OrderStatus::Shipped) && $admin->can('ship', $order);
    $canComplete = $order->status->canChangeTo(OrderStatus::Completed) && $admin->can('complete', $order);
    $canRefund = $order->status->canChangeTo(OrderStatus::Refunded) && $admin->can('refund', $order);
    $canCancel = $order->status->canChangeTo(OrderStatus::Canceled) && $admin->can('cancel', $order);
    $canConfirmPayment = $order->awaitsManualPayment() && $admin->can('confirmPayment', $order);
    $gateway = OrderService::gatewayName($order->payment_method);
    $customerUrl = $order->user && Route::has('admin.customers.show') && $admin->can('view', $order->user)
        ? route('admin.customers.show', $order->user)
        : null;
@endphp

<x-layouts.admin :title="'订单 #'.$order->number">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="'订单 #'.$order->number" :description="'下单时间 '.$order->created_at->format('Y-m-d H:i')" :back="route('admin.orders.index')">
            <x-slot:actions>
                <x-admin.badge :color="$order->status->getColor()" class="px-3 py-1 text-xs">{{ $order->status->getLabel() }}</x-admin.badge>
                @if ($canConfirmPayment)
                    <button type="button" class="adm-btn adm-btn-primary" @click="$dispatch('open-modal', 'confirm-payment')"><x-admin.icon name="money" class="h-4 w-4" /> 确认收款</button>
                @endif
                @if ($canShip)
                    <button type="button" class="adm-btn adm-btn-primary" @click="$dispatch('open-modal', 'ship')"><x-admin.icon name="truck" class="h-4 w-4" /> 标记为已发货</button>
                @endif
                @if ($canComplete)
                    <form method="POST" action="{{ route('admin.orders.complete', $order) }}" x-data x-confirm="{ title: '标记为已完成', message: '确认顾客已收到货物？' }">
                        @csrf
                        <button type="submit" class="adm-btn adm-btn-primary"><x-admin.icon name="check-circle" class="h-4 w-4" /> 标记为已完成</button>
                    </form>
                @endif
                @if ($canRefund)
                    <button type="button" class="adm-btn adm-btn-secondary text-rose-600 hover:text-rose-700" @click="$dispatch('open-modal', 'refund')"><x-admin.icon name="undo" class="h-4 w-4" /> 记录退款</button>
                @endif
                @if ($canCancel)
                    <button type="button" class="adm-btn adm-btn-secondary text-rose-600 hover:text-rose-700" @click="$dispatch('open-modal', 'cancel')"><x-admin.icon name="x-circle" class="h-4 w-4" /> 取消订单</button>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <div class="min-w-0 space-y-6 xl:col-span-2">
                <x-admin.card title="订单信息">
                    <dl class="grid gap-x-6 gap-y-4 text-[13px] sm:grid-cols-2 lg:grid-cols-4">
                        <div><dt class="text-[11px] font-bold text-slate-400">付款时间</dt><dd class="mt-0.5 font-semibold">{{ $order->paid_at?->format('Y-m-d H:i') ?? '未付款' }}</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-400">支付方式</dt><dd class="mt-0.5 font-semibold">{{ $order->payment_method ? $gateway : '—' }}</dd></div>
                        <div><dt class="text-[11px] font-bold text-slate-400">配送方式</dt><dd class="mt-0.5 font-semibold">{{ $order->shipping_method_name ?? '—' }}</dd></div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">物流单号</dt>
                            <dd class="mt-0.5 font-semibold">
                                @if ($order->tracking_number && $order->tracking_url)
                                    <a href="{{ $order->tracking_url }}" target="_blank" rel="noopener noreferrer" class="text-sky-700 hover:underline">{{ $order->tracking_number }} ↗</a>
                                @elseif ($order->tracking_url)
                                    <a href="{{ $order->tracking_url }}" target="_blank" rel="noopener noreferrer" class="text-sky-700 hover:underline">物流查询 ↗</a>
                                @else
                                    {{ $order->tracking_number ?? '—' }}
                                @endif
                            </dd>
                        </div>
                        @if ($order->isAwaitingPayment() && $order->expires_at)
                            <div><dt class="text-[11px] font-bold text-slate-400">付款截止</dt><dd class="mt-0.5 font-semibold text-amber-700">{{ $order->expires_at->format('Y-m-d H:i') }}</dd></div>
                        @endif
                        @if ($order->shipped_at)
                            <div><dt class="text-[11px] font-bold text-slate-400">发货时间</dt><dd class="mt-0.5 font-semibold">{{ $order->shipped_at->format('Y-m-d H:i') }}</dd></div>
                        @endif
                        <div class="sm:col-span-2 lg:col-span-4">
                            <dt class="text-[11px] font-bold text-slate-400">顾客备注</dt>
                            <dd class="mt-0.5 whitespace-pre-line">{{ $order->customer_note ?: '—' }}</dd>
                        </div>
                    </dl>
                </x-admin.card>

                <x-admin.card title="商品明细" :padding="false">
                    <div class="overflow-x-auto">
                        <table class="adm-table">
                            <thead>
                                <tr><th>商品</th><th>规格</th><th>SKU</th><th class="text-right">单价</th><th class="text-right">数量</th><th class="text-right">小计</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($order->items as $item)
                                    <tr>
                                        <td class="font-semibold text-slate-800">{{ $item->name }}</td>
                                        <td>{{ $item->variant_name ?: '—' }}</td>
                                        <td class="font-mono text-xs">{{ $item->sku ?: '—' }}</td>
                                        <td class="text-right font-mono">{{ Money::format($item->unit_price) }}</td>
                                        <td class="text-right font-mono">{{ $item->quantity }}</td>
                                        <td class="text-right font-mono font-bold">{{ Money::format($item->line_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <dl class="space-y-1.5 border-t border-slate-100 px-6 py-4 text-[13px]">
                        <div class="flex justify-between"><dt class="text-slate-500">商品总额</dt><dd class="font-mono">{{ Money::format($order->subtotal) }}</dd></div>
                        @if ($order->discount_total > 0)
                            <div class="flex justify-between"><dt class="text-slate-500">优惠{{ $order->coupon_code ? '（'.$order->coupon_code.'）' : '' }}</dt><dd class="font-mono text-emerald-700">−{{ Money::format($order->discount_total) }}</dd></div>
                        @endif
                        <div class="flex justify-between"><dt class="text-slate-500">运费</dt><dd class="font-mono">{{ Money::format($order->shipping_total) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">{{ $order->tax_name ?: '税费' }}</dt><dd class="font-mono">{{ Money::format($order->tax_total) }}</dd></div>
                        <div class="flex justify-between border-t border-slate-100 pt-2 text-[15px] font-extrabold text-slate-900"><dt>实付总额</dt><dd class="font-mono">{{ Money::format($order->total) }}</dd></div>
                    </dl>
                </x-admin.card>

                <x-admin.card title="状态记录" :padding="false">
                    <ol class="divide-y divide-slate-100">
                        @forelse ($order->history->sortByDesc('id') as $entry)
                            <li class="flex flex-wrap items-start justify-between gap-3 px-6 py-3 text-[13px]">
                                <div class="flex min-w-0 items-start gap-3">
                                    <x-admin.badge :color="$entry->to_status->getColor()">{{ $entry->to_status->getLabel() }}</x-admin.badge>
                                    <span class="min-w-0 text-slate-600">{{ $entry->note ?: '—' }}</span>
                                </div>
                                <div class="text-right text-[11px] text-slate-400">
                                    <div>{{ $entry->created_at->format('Y-m-d H:i') }}</div>
                                    <div>{{ $entry->admin?->name ?? '系统' }}</div>
                                </div>
                            </li>
                        @empty
                            <li class="px-6 py-6 text-center text-xs text-slate-400">还没有状态变更。</li>
                        @endforelse
                    </ol>
                </x-admin.card>
            </div>

            <div class="space-y-6">
                <x-admin.card title="顾客与收货信息">
                    <dl class="space-y-4 text-[13px]">
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">联系邮箱</dt>
                            <dd class="mt-0.5 font-semibold break-all"><a href="mailto:{{ $order->email }}" class="hover:text-sky-700">{{ $order->email }}</a></dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">顾客账号</dt>
                            <dd class="mt-0.5 font-semibold">
                                @if ($order->user && $customerUrl)
                                    <a href="{{ $customerUrl }}" class="text-sky-700 hover:underline">{{ $order->user->name }}</a>
                                @else
                                    {{ $order->user?->name ?? '访客下单' }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">收货地址</dt>
                            <dd class="mt-0.5 leading-relaxed">
                                @foreach ($order->shippingAddressLines() as $line)
                                    <div>{{ $line }}</div>
                                @endforeach
                            </dd>
                        </div>
                    </dl>
                    <x-admin.customer-records-link :link="$records" class="mt-4" />
                </x-admin.card>
            </div>
        </div>
    </div>

    <x-slot:overlays>
        @if ($canShip)
            <x-admin.modal name="ship" title="标记为已发货" description="顾客会收到一封带物流信息的发货邮件。" :show="$errors->ship->any()">
                <form method="POST" action="{{ route('admin.orders.ship', $order) }}" class="space-y-4">
                    @csrf
                    <x-admin.input name="tracking_number" label="物流单号" bag="ship" maxlength="255" />
                    <x-admin.input name="tracking_url" label="物流查询链接" type="url" bag="ship" maxlength="500" placeholder="https://" />
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'ship')">取消</button>
                        <button type="submit" class="adm-btn adm-btn-primary">确认发货</button>
                    </div>
                </form>
            </x-admin.modal>
        @endif

        @if ($canConfirmPayment)
            <x-admin.modal name="confirm-payment" title="确认收到银行转账"
                           :description="'确认已收到 '.Money::format($order->total).'（'.$order->currency.'）后再操作。订单会变成已付款，顾客收到付款确认邮件，之后可以发货。'"
                           :show="$errors->confirmPayment->any()">
                <form method="POST" action="{{ route('admin.orders.confirm-payment', $order) }}" class="space-y-4">
                    @csrf
                    <x-admin.input name="reference" label="银行水单号 / 交易流水号" bag="confirmPayment" maxlength="255" hint="可选，方便以后对账。" />
                    <x-admin.field name="note" label="备注" bag="confirmPayment">
                        <textarea name="note" rows="2" maxlength="1000" class="adm-input" placeholder="例如：到账 4,500.00 USD，扣手续费 25 USD">{{ old('note') }}</textarea>
                    </x-admin.field>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'confirm-payment')">返回</button>
                        <button type="submit" class="adm-btn adm-btn-primary">确认收款</button>
                    </div>
                </form>
            </x-admin.modal>
        @endif

        @if ($canRefund)
            <x-admin.modal name="refund" title="记录退款" :description="'请先在 '.$gateway.' 后台给顾客退款，再在这里记录。库存不会自动退回。'" :show="$errors->refund->any()">
                <form method="POST" action="{{ route('admin.orders.refund', $order) }}" class="space-y-4">
                    @csrf
                    <x-admin.field name="note" label="备注" bag="refund">
                        <textarea name="note" rows="2" maxlength="1000" class="adm-input">{{ old('note') }}</textarea>
                    </x-admin.field>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'refund')">取消</button>
                        <button type="submit" class="adm-btn adm-btn-danger">记录退款</button>
                    </div>
                </form>
            </x-admin.modal>
        @endif

        @if ($canCancel)
            <x-admin.modal name="cancel" title="取消订单"
                           :description="$order->status === OrderStatus::Paid ? '商品会退回库存。这笔订单已付款，请同时在 '.$gateway.' 后台给顾客退款。' : '商品会退回库存。'"
                           :show="$errors->cancel->any()">
                <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="space-y-4">
                    @csrf
                    <x-admin.field name="note" label="取消原因" bag="cancel">
                        <textarea name="note" rows="2" maxlength="1000" class="adm-input">{{ old('note') }}</textarea>
                    </x-admin.field>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'cancel')">返回</button>
                        <button type="submit" class="adm-btn adm-btn-danger">确认取消订单</button>
                    </div>
                </form>
            </x-admin.modal>
        @endif
    </x-slot:overlays>
</x-layouts.admin>
