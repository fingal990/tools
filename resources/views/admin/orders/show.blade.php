@use('App\Enums\OrderStatus')
@use('App\Services\OrderService')
@use('App\Support\Money')
@php
    $admin = auth('admin')->user();
    $canShip = $order->status->canChangeTo(OrderStatus::Shipped) && $admin->can('ship', $order);
    $canComplete = $order->status->canChangeTo(OrderStatus::Completed) && $admin->can('complete', $order);
    $canRefund = $order->status->canChangeTo(OrderStatus::Refunded) && $admin->can('refund', $order);
    $canCancel = $order->status->canChangeTo(OrderStatus::Canceled) && $admin->can('cancel', $order);
    $gateway = OrderService::gatewayName($order->payment_method);
    $canRecordPayment = $order->takesManualPayments() && $admin->can('recordPayment', $order);
    // 订金还没收齐时，页头的收款按钮是「登记收款」（金额填好订金）；「确认收款」会把全部金额一次记成已收
    $depositFirst = $canRecordPayment && $order->depositDue() > 0;
    $canConfirmPayment = $order->awaitsManualPayment() && $admin->can('confirmPayment', $order) && ! $depositFirst;
    $payments = $order->payments->where('status', App\Models\Payment::STATUS_SUCCEEDED)->sortBy('id');
    $unapplied = $payments->where('kind', App\Models\Payment::KIND_UNAPPLIED);
    $waitingForMoney = in_array($order->status, [OrderStatus::Pending, OrderStatus::InProduction], true);
    // 已收过钱的订单取消时提醒退款；网上付款的已付款订单在支付平台后台退款
    $refundHint = $order->amount_paid > 0 && ($order->status !== OrderStatus::Paid || $order->payment_method === 'bank_transfer')
        ? '记得退还已收的 '.Money::format($order->amount_paid).'。'
        : ($order->status === OrderStatus::Paid ? '这笔订单已付款，请同时在 '.$gateway.' 后台给顾客退款。' : null);
    $customerUrl = $order->user && Route::has('admin.customers.show') && $admin->can('view', $order->user)
        ? route('admin.customers.show', $order->user)
        : null;
    $canEdit = $admin->can('update', $order);
    $quoteUrl = $order->quote && $admin->can('view', $order->quote) ? route('admin.quotes.show', $order->quote) : null;
@endphp

<x-layouts.admin :title="'订单 #'.$order->number">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="'订单 #'.$order->number" :description="'下单时间 '.$order->created_at->format('Y-m-d H:i')" :back="route('admin.orders.index')">
            <x-slot:actions>
                <x-admin.badge :color="$order->status->getColor()" class="px-3 py-1 text-xs">{{ $order->statusLabel() }}</x-admin.badge>
                @if ($canEdit)
                    <a href="{{ route('admin.orders.edit', $order) }}" class="adm-btn adm-btn-secondary" title="还没收到付款，可以修改明细和金额"><x-admin.icon name="pencil" class="h-4 w-4" /> 编辑订单</a>
                @endif
                @if ($depositFirst)
                    <button type="button" class="adm-btn adm-btn-primary" @click="$dispatch('open-modal', 'record-payment')" title="收到订金后登记，订单变成「生产中」"><x-admin.icon name="money" class="h-4 w-4" /> 登记收款</button>
                @elseif ($canConfirmPayment)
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
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">来源</dt>
                            <dd class="mt-0.5 font-semibold">
                                {{ $order->sourceLabel() }}
                                @if ($order->createdByAdmin)
                                    <span class="font-normal text-slate-500">· {{ $order->createdByAdmin->name }}</span>
                                @endif
                            </dd>
                        </div>
                        @if ($order->quote)
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">来自报价单</dt>
                                <dd class="mt-0.5 font-semibold">
                                    @if ($quoteUrl)
                                        <a href="{{ $quoteUrl }}" class="font-mono text-sky-700 hover:underline">{{ $order->quote->number }}</a>
                                    @else
                                        <span class="font-mono">{{ $order->quote->number }}</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                        <div><dt class="text-[11px] font-bold text-slate-400">付款时间</dt><dd class="mt-0.5 font-semibold">{{ $order->paid_at?->format('Y-m-d H:i') ?? ($order->amount_paid > 0 ? '未付清' : '未付款') }}</dd></div>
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
                        @if ($order->payment_terms)
                            <div class="sm:col-span-2 lg:col-span-4">
                                <dt class="text-[11px] font-bold text-slate-400">付款条款</dt>
                                <dd class="mt-0.5 whitespace-pre-line">{{ $order->payment_terms }}</dd>
                            </div>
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
                                        <td class="font-semibold text-slate-800">
                                            {{ $item->name }}
                                            @if ($item->note)
                                                <div class="text-[11px] font-normal text-slate-500">{{ $item->note }}</div>
                                            @endif
                                        </td>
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

                <x-admin.card title="收款记录" :padding="false" id="payments">
                    @if ($canRecordPayment)
                        <x-slot:actions>
                            <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('open-modal', 'record-payment')"><x-admin.icon name="money" class="h-4 w-4" /> 登记收款</button>
                        </x-slot:actions>
                    @endif
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-4 px-6 py-4 text-[13px] lg:grid-cols-4">
                        @if ($order->hasDeposit())
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">订金（{{ round($order->deposit_amount / $order->total * 100) }}%）</dt>
                                <dd class="mt-0.5 font-mono font-semibold">{{ Money::format($order->deposit_amount) }}</dd>
                                <dd class="text-[11px] text-slate-400">
                                    @if ($order->deposit_paid_at)
                                        {{ $order->deposit_paid_at->format('Y-m-d') }} 付清
                                    @elseif ($order->depositDue() > 0)
                                        还差 {{ Money::format($order->depositDue()) }}
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">尾款</dt>
                                <dd class="mt-0.5 font-mono font-semibold">{{ Money::format($order->total - $order->deposit_amount) }}</dd>
                            </div>
                        @else
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">订单总额</dt>
                                <dd class="mt-0.5 font-mono font-semibold">{{ Money::format($order->total) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">已收</dt>
                            <dd class="mt-0.5 font-mono font-semibold text-emerald-700">{{ Money::format($order->amount_paid) }}</dd>
                        </div>
                        @if ($waitingForMoney)
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">待收</dt>
                                <dd class="mt-0.5 font-mono font-semibold text-amber-700">{{ Money::format($order->balanceDue()) }}</dd>
                            </div>
                        @endif
                    </dl>
                    <div class="overflow-x-auto border-t border-slate-100">
                        {{-- 付款方式放在类型下面，少一列，电脑上一屏放得下备注 --}}
                        <table class="adm-table is-compact">
                            <thead>
                                <tr><th>到账日期</th><th>类型 / 付款方式</th><th class="text-right">金额</th><th>银行水单号</th><th>经办人</th><th>备注</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($payments as $payment)
                                    <tr>
                                        <td class="whitespace-nowrap font-mono text-xs">{{ ($payment->received_at ?? $payment->updated_at)->format('Y-m-d') }}</td>
                                        <td>
                                            <x-admin.badge :color="$payment->kind === App\Models\Payment::KIND_UNAPPLIED ? 'danger' : 'gray'">{{ $payment->kindLabel() }}</x-admin.badge>
                                            <div class="mt-1 whitespace-nowrap text-[11px] text-slate-500">{{ OrderService::gatewayName($payment->gateway) }}</div>
                                        </td>
                                        <td class="whitespace-nowrap text-right font-mono font-bold">{{ Money::format($payment->amount) }}</td>
                                        <td class="min-w-[7rem] font-mono text-xs break-words">{{ $payment->reference ?: '—' }}</td>
                                        <td class="whitespace-nowrap">{{ $payment->admin?->name ?? '系统' }}</td>
                                        <td class="min-w-[10rem] text-slate-600">{{ $payment->note ?: '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-6 text-center text-xs text-slate-400">还没有收到付款。</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($unapplied->isNotEmpty())
                        <p class="border-t border-slate-100 px-6 py-3 text-xs font-semibold text-rose-600">
                            标着「未计入，需退款」的网上付款是在这笔订单已经按银行转账收款后才到账的，没有算进已收。请在支付平台后台给顾客退款。
                        </p>
                    @endif
                </x-admin.card>

                <x-admin.card title="状态记录" :padding="false">
                    <ol class="divide-y divide-slate-100">
                        @forelse ($order->history->sortByDesc('id') as $entry)
                            {{-- 收款的备注很长（金额、水单号、还差多少、经办人写的备注）：电脑上时间和经办人固定在右边，手机上放在下面一行 --}}
                            <li class="flex flex-col gap-1.5 px-6 py-3 text-[13px] sm:flex-row sm:items-start sm:justify-between sm:gap-3">
                                <div class="flex min-w-0 flex-1 items-start gap-3">
                                    <x-admin.badge :color="$entry->to_status->getColor()">{{ $entry->to_status->getLabel() }}</x-admin.badge>
                                    <span class="min-w-0 text-slate-600">{{ $entry->note ?: '—' }}</span>
                                </div>
                                <div class="flex gap-2 text-[11px] text-slate-400 sm:block sm:shrink-0 sm:text-right">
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

                <x-admin.card id="proforma" title="形式发票（PI）" class="scroll-mt-6"
                              :description="'按订单现在的明细、金额和收款生成英文 PDF，编号 '.$proforma['number'].'，版式和报价单一样。'">
                    <div class="space-y-4">
                        @if (session('proforma_error'))
                            <p role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[13px] break-words text-rose-700">{{ session('proforma_error') }}</p>
                        @endif
                        @if ($proforma['canSend'] && ! $proforma['delivers'])
                            <div role="alert" class="flex gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] leading-relaxed text-amber-800" data-mail-not-delivered>
                                <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                                <p>发信服务器还没配好，邮件发不出去。请联系技术人员；现在可以下载 PI，用自己的邮箱发给客户。</p>
                            </div>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('admin.orders.proforma', $order) }}" class="adm-btn adm-btn-secondary"><x-admin.icon name="download" class="h-4 w-4" /> 下载 PI</a>
                            @if ($proforma['canSend'] && $proforma['delivers'])
                                <button type="button" class="adm-btn adm-btn-primary" @click="$dispatch('open-modal', 'send-proforma')"><x-admin.icon name="mail" class="h-4 w-4" /> 发给客户</button>
                            @endif
                        </div>
                        <p class="text-[12px] leading-relaxed text-slate-500">卖方的公司全称和税号在 店铺设置 → 报价单 里填写；条款和银行信息和报价单 PDF 用的一样，付款条款优先用这张订单上填的。</p>
                    </div>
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
                           :description="'确认已收到 '.Money::format($order->balanceDue()).'（'.$order->currency.'）后再操作。订单会变成已付款，顾客收到付款确认邮件，之后可以发货。'.($canRecordPayment ? '只收到订金或一部分时，请用「收款记录」里的「登记收款」。' : '')"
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

        @if ($canRecordPayment)
            @php
                $suggested = $order->amountDueNow();
                $recordDescription = ($order->depositDue() > 0
                    ? '订金到账后，订单变成「生产中」，顾客收到订金到账邮件；全部付清后变成「已付款」，可以发货。'
                    : '全部付清后，订单变成「已付款」，顾客收到付款确认邮件，之后可以发货。').'登记后不能修改或删除，请先核对金额。';
            @endphp
            <x-admin.modal name="record-payment" title="登记收款" :description="$recordDescription" :show="$errors->recordPayment->any()">
                <form method="POST" action="{{ route('admin.orders.record-payment', $order) }}" class="space-y-4" x-data
                      x-confirm="{ title: '登记收款', message: '确认已收到 ' + Number($el.elements.amount.value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + @js($order->currency) + '（到账日期 ' + $el.elements.received_at.value + '）？登记后不能修改或删除。', confirmText: '登记' }">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.input name="amount" id="record-amount" label="收款金额" type="number" min="0.01" step="0.01" inputmode="decimal" prefix="$" bag="recordPayment" required
                                       :value="number_format($suggested / 100, 2, '.', '')"
                                       :hint="$order->depositDue() > 0 ? '已填订金还差的金额。一共待收 '.Money::format($order->balanceDue()).'。' : '已填待收的全部金额，只收到一部分时改成实际到账的金额。'" />
                        <x-admin.input name="received_at" id="record-received-at" label="到账日期" type="date" bag="recordPayment" required
                                       :value="now()->toDateString()" :max="App\Http\Controllers\Admin\OrderController::latestReceivedDate()" />
                    </div>
                    <x-admin.input name="reference" id="record-reference" label="银行水单号 / 交易流水号" bag="recordPayment" maxlength="255" hint="可选，方便以后对账。" />
                    <x-admin.field name="note" label="备注" bag="recordPayment" for="record-note">
                        <textarea id="record-note" name="note" rows="2" maxlength="255" class="adm-input" placeholder="例如：客户付了 30% 订金，扣手续费 25 USD">{{ $errors->recordPayment->any() ? old('note') : '' }}</textarea>
                    </x-admin.field>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'record-payment')">返回</button>
                        <button type="submit" class="adm-btn adm-btn-primary">登记收款</button>
                    </div>
                </form>
            </x-admin.modal>
        @endif

        @if ($canRefund)
            <x-admin.modal name="refund" title="记录退款"
                           :description="($order->payment_method === 'bank_transfer'
                               ? '请先把已收的 '.Money::format($order->amount_paid).' 通过银行转账退给顾客，再在这里记录。'
                               : '请先在 '.$gateway.' 后台给顾客退款，再在这里记录。').'库存不会自动退回。'"
                           :show="$errors->refund->any()">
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
                           :description="'商品会退回库存。'.$refundHint"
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
        @if ($proforma['canSend'] && $proforma['delivers'])
            <x-admin.modal name="send-proforma" title="把形式发票发给客户" width="max-w-2xl" :show="session()->has('proforma_error')"
                           :description="'邮件里附上 '.$proforma['number'].'.pdf，当场发出。客户看到的发件人是「'.config('app.name').'」，点回复时回到你的邮箱 '.auth('admin')->user()->email.'。'">
                <form method="POST" action="{{ route('admin.orders.proforma.send', $order) }}" class="space-y-4" data-proforma-send
                      x-data="{ sending: false }" @submit="sending = true" @pageshow.window="sending = false">
                    @csrf
                    <p class="text-[13px] text-slate-500">收件人：<span class="font-semibold break-words text-slate-800">{{ $order->email }}</span></p>
                    <x-admin.input name="subject" id="proforma-subject" label="邮件主题" :value="$proforma['mail']['subject']" required maxlength="255" />
                    <x-admin.textarea name="body" id="proforma-body" label="正文" :value="$proforma['mail']['body']" required rows="10" maxlength="10000"
                                      hint="写英文纯文本，空一行分段。邮件最后会自动加上你的名字、店铺名称和联系方式。" />
                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'send-proforma')">取消</button>
                        <button type="submit" class="adm-btn adm-btn-primary" :disabled="sending">
                            <x-admin.icon name="mail" class="h-4 w-4" /> <span x-text="sending ? '正在发送…' : '发送'">发送</span>
                        </button>
                    </div>
                </form>
            </x-admin.modal>
        @endif
    </x-slot:overlays>
</x-layouts.admin>
