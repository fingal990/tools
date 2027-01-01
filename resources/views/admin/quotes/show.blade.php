@use('App\Enums\QuoteStatus')
@php
    $s = $screen->summary;
    $mailto = $quote->email ? 'mailto:'.$quote->email.'?subject='.rawurlencode('Re: '.config('app.name').' quotation '.$quote->number) : null;
    $whatsapp = $quote->phone ? preg_replace('/\D+/', '', $quote->phone) : null;
    $canUpdate = auth('admin')->user()->can('update', $quote);
    // 「已生成」只由前台产生，后台不能选；还没提交询盘的报价单留空表示不改状态
    $statusOptions = collect(QuoteStatus::adminChoices())->mapWithKeys(fn (QuoteStatus $status) => [$status->value => $status->label()])->all();
    // 后台开单：一张报价单只生成一张订单（取消了的不算），已经有订单时链接到它
    $canViewOrders = auth('admin')->user()->can('viewAny', App\Models\Order::class);
    $canCreateOrder = auth('admin')->user()->can('create', App\Models\Order::class);
    $activeOrder = $quote->orders->first(fn (App\Models\Order $order) => $order->status !== App\Enums\OrderStatus::Canceled);
@endphp
<x-layouts.admin title="报价单">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="'报价单 '.$quote->number" :back="route('admin.quotes.index')"
                             :description="$quote->isSubmitted()
                                 ? '顾客已提交询盘。'.($reply ? '在「回复客户」里给顾客发邮件，发出后新询盘自动改成「已联系」；回复和其他跟进都记在「跟进记录」里。' : '先用邮件回复顾客。')
                                 : '顾客只生成了报价单，还没有提交询盘，所以没有联系方式。'">
            <x-slot:actions>
                @can('delete', $quote)
                    <x-admin.delete-button :action="route('admin.quotes.destroy', $quote)" title="删除报价单" message="删除后顾客的报价链接也会失效，跟进记录会一起删除。" label="删除" />
                @endcan
                <a href="{{ route('admin.quotes.pdf', $quote) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="doc" class="h-4 w-4" /> PDF</a>
                @if ($activeOrder && $canViewOrders)
                    <a href="{{ route('admin.orders.show', $activeOrder) }}" class="adm-btn adm-btn-secondary" title="这张报价单已经生成了订单"><x-admin.icon name="cart" class="h-4 w-4" /> 订单 #{{ $activeOrder->number }}</a>
                @elseif (! $activeOrder && $canCreateOrder)
                    <a href="{{ route('admin.orders.create', ['quote' => $quote->id]) }}" class="adm-btn adm-btn-secondary" title="按报价单的明细开订单，保存后报价单改为「已成交」"><x-admin.icon name="cart" class="h-4 w-4" /> 生成订单</a>
                @endif
                <a href="{{ route('quotes.show', $quote) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 顾客页面</a>
                @if ($reply)
                    <a href="#customer-reply" class="adm-btn adm-btn-primary"><x-admin.icon name="mail" class="h-4 w-4" /> 回复客户</a>
                @elseif ($mailto)
                    <a href="{{ $mailto }}" class="adm-btn adm-btn-primary"><x-admin.icon name="mail" class="h-4 w-4" /> 用邮件回复</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid gap-6 xl:grid-cols-[1fr_320px]">
            <div class="min-w-0 space-y-6">
                <x-admin.card title="报价明细" :description="($s['product_name'] ?? '').' · P'.($s['pixel_pitch'] ?? '')">
                    <x-slot:actions>
                        <x-admin.badge :color="$quote->status->color()">{{ $quote->status->label() }}</x-admin.badge>
                    </x-slot:actions>
                    @include('storefront.quote.partials.result', ['screen' => $screen])
                </x-admin.card>

                @if ($quote->message)
                    <x-admin.card title="顾客留言">
                        <p class="text-[14px] leading-relaxed whitespace-pre-line text-slate-800">{{ $quote->message }}</p>
                    </x-admin.card>
                @endif
            </div>

            <div class="min-w-0 space-y-6">
                <x-admin.card title="顾客信息">
                    @if ($quote->isSubmitted())
                        <dl class="space-y-3.5 text-[13px]">
                            <div><dt class="text-[11px] font-bold text-slate-400">姓名</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $quote->name }}</dd></div>
                            <div><dt class="text-[11px] font-bold text-slate-400">邮箱</dt><dd class="mt-0.5 break-all"><a href="{{ $mailto }}" class="font-semibold text-sky-700 hover:underline">{{ $quote->email }}</a></dd></div>
                            @if ($quote->company)
                                <div><dt class="text-[11px] font-bold text-slate-400">公司</dt><dd class="mt-0.5 text-slate-700">{{ $quote->company }}</dd></div>
                            @endif
                            @if ($quote->phone)
                                <div><dt class="text-[11px] font-bold text-slate-400">WhatsApp / 电话</dt>
                                    <dd class="mt-0.5 text-slate-700">{{ $quote->phone }}
                                        @if ($whatsapp) <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="ml-1 text-[11px] font-bold text-emerald-700 hover:underline">WhatsApp</a> @endif
                                    </dd>
                                </div>
                            @endif
                            @if ($quote->country)
                                <div><dt class="text-[11px] font-bold text-slate-400">国家/地区</dt><dd class="mt-0.5 text-slate-700">{{ config('countries.'.$quote->country, $quote->country) }}</dd></div>
                            @endif
                            <div><dt class="text-[11px] font-bold text-slate-400">提交时间</dt><dd class="mt-0.5 text-slate-700">{{ $quote->submitted_at?->format('Y-m-d H:i') }}</dd></div>
                            @if ($quote->user)
                                <div><dt class="text-[11px] font-bold text-slate-400">会员账号</dt><dd class="mt-0.5">
                                    @can('view', $quote->user)
                                        <a href="{{ route('admin.customers.show', $quote->user) }}" class="font-semibold text-sky-700 hover:underline">{{ $quote->user->email }}</a>
                                    @else
                                        {{ $quote->user->email }}
                                    @endcan
                                </dd></div>
                            @endif
                        </dl>
                    @else
                        <p class="text-[13px] text-slate-500">顾客还没有提交询盘，只生成了报价单。</p>
                    @endif
                    <x-admin.customer-records-link :link="$records" class="mt-4" />
                    <p class="mt-4 border-t border-slate-100 pt-3 text-[11px] text-slate-400">生成于 {{ $quote->created_at?->format('Y-m-d H:i') }} · IP {{ $quote->ip ?: '—' }}</p>
                </x-admin.card>

                @if (($canViewOrders && $quote->orders->isNotEmpty()) || (! $activeOrder && $canCreateOrder))
                    <x-admin.card title="订单">
                        @if ($canViewOrders && $quote->orders->isNotEmpty())
                            <ul class="space-y-2 text-[13px]">
                                @foreach ($quote->orders as $order)
                                    <li class="flex items-center justify-between gap-2">
                                        <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-bold text-sky-700 hover:underline">#{{ $order->number }}</a>
                                        <span class="flex items-center gap-2">
                                            <x-admin.badge :color="$order->status->getColor()">{{ $order->statusLabel() }}</x-admin.badge>
                                            <span class="font-mono text-slate-700">{{ App\Support\Money::format($order->total) }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if (! $activeOrder && $canCreateOrder)
                            <p @class(['text-[12px] text-slate-500', 'mt-4 border-t border-slate-100 pt-3' => $canViewOrders && $quote->orders->isNotEmpty()])>
                                按报价单里收费的行和已含在箱体价格里的行开一张订单，单价和数量可以改；保存后报价单改为「已成交」。
                            </p>
                            <a href="{{ route('admin.orders.create', ['quote' => $quote->id]) }}" class="adm-btn adm-btn-secondary mt-3 w-full"><x-admin.icon name="cart" class="h-4 w-4" /> 生成订单</a>
                        @elseif ($activeOrder)
                            {{-- 发货、完成、退款后订单不能再取消 --}}
                            <p class="mt-3 text-[12px] text-slate-500">一张报价单只生成一张订单。{{ $activeOrder->status->canChangeTo(App\Enums\OrderStatus::Canceled) ? '要重新开单，先取消这张订单。' : '' }}</p>
                        @endif
                    </x-admin.card>
                @endif

                <x-admin.card title="状态和负责人">
                    @if ($canUpdate)
                        <form method="POST" action="{{ route('admin.quotes.update', $quote) }}" class="space-y-4">
                            @csrf
                            @method('PATCH')
                            <x-admin.select name="status" label="状态" :options="$statusOptions" :value="$quote->status->value"
                                            :placeholder="$quote->status === QuoteStatus::Generated ? '顾客还没提交询盘' : null" />
                            <x-admin.select name="assigned_admin_id" label="负责人" :options="$assignees->pluck('name', 'id')->all()" :value="$quote->assigned_admin_id" placeholder="未分配"
                                            hint="指派给别人时，会发邮件提醒负责人。顾客第一次提交询盘时，会自动轮流分配给打开了「接收新线索」的同事。" />
                            <button type="submit" class="adm-btn adm-btn-secondary w-full">保存</button>
                        </form>
                    @else
                        <dl class="space-y-3 text-[13px]">
                            <div><dt class="text-[11px] font-bold text-slate-400">状态</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $quote->status->label() }}</dd></div>
                            <div><dt class="text-[11px] font-bold text-slate-400">负责人</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $quote->assignee?->name ?? '未分配' }}</dd></div>
                        </dl>
                    @endif
                    @if ($quote->last_activity_at)
                        <p class="mt-4 text-[11px] text-slate-400">最后跟进：{{ $quote->last_activity_at->format('Y-m-d H:i') }}</p>
                    @endif
                </x-admin.card>

                @if ($reply)
                    <x-admin.customer-reply :action="route('admin.quotes.reply', $quote)" :email="$quote->email" :name="$quote->name"
                                            :templates="$reply['templates']" :subject="$reply['subject']" :delivers="$reply['delivers']" />
                @endif
                <x-admin.card title="跟进记录" description="只在后台显示，顾客看不到。回复客户、改状态和指派负责人会自动记下来。">
                    @if ($canUpdate)
                        <form method="POST" action="{{ route('admin.quotes.update', $quote) }}" class="mb-6">
                            @csrf
                            @method('PATCH')
                            <x-admin.textarea name="note" label="添加备注" rows="3" maxlength="5000" placeholder="例如：已发报价单，客户下周确认尺寸。" hint="添加后不能修改，最新的显示在最上面。" />
                            <div class="mt-3 flex justify-end">
                                <button type="submit" class="adm-btn adm-btn-secondary adm-btn-sm"><x-admin.icon name="plus" class="h-3.5 w-3.5" /> 添加备注</button>
                            </div>
                        </form>
                    @endif

                    <x-admin.follow-up-timeline :notes="$quote->notes" />
                </x-admin.card>
            </div>
        </div>
    </div>
</x-layouts.admin>
