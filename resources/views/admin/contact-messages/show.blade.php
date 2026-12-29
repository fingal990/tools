@php
    $me = auth('admin')->user();
    $handled = $contactMessage->isHandled();
    $subject = 'Re: '.config('app.name').($contactMessage->order_number ? ' #'.$contactMessage->order_number : '');
    $mailto = 'mailto:'.$contactMessage->email.'?subject='.rawurlencode($subject);
@endphp
<x-layouts.admin title="客户留言与询盘">
    <div class="mx-auto w-full max-w-4xl space-y-6">
        <x-admin.page-header :title="'留言：'.$contactMessage->name" :back="route('admin.contact-messages.index')">
            <x-slot:actions>
                @can('delete', $contactMessage)
                    <x-admin.delete-button :action="route('admin.contact-messages.destroy', $contactMessage)" title="删除留言" message="删除后无法恢复。" label="删除" />
                @endcan
                @can('update', $contactMessage)
                    <form method="POST" action="{{ route('admin.contact-messages.update', $contactMessage) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="handled" value="{{ $handled ? 0 : 1 }}">
                        <button type="submit" class="adm-btn adm-btn-secondary">
                            <x-admin.icon :name="$handled ? 'undo' : 'check'" class="h-4 w-4" /> {{ $handled ? '改回未处理' : '标记为已处理' }}
                        </button>
                    </form>
                @endcan
                <a href="{{ $mailto }}" class="adm-btn adm-btn-primary"><x-admin.icon name="mail" class="h-4 w-4" /> 用邮件回复</a>
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid gap-6 lg:grid-cols-[1fr_280px]">
            <x-admin.card title="留言内容">
                <x-slot:actions>
                    @if ($handled)
                        <x-admin.badge color="success">已处理 · {{ $contactMessage->handled_at->format('Y-m-d H:i') }}</x-admin.badge>
                    @else
                        <x-admin.badge color="warning">未处理</x-admin.badge>
                    @endif
                </x-slot:actions>
                <p class="text-[14px] leading-relaxed whitespace-pre-line text-slate-800">{{ $contactMessage->message }}</p>
            </x-admin.card>

            <x-admin.card title="顾客信息">
                <dl class="space-y-3.5 text-[13px]">
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">姓名</dt>
                        <dd class="mt-0.5 font-semibold text-slate-800">{{ $contactMessage->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">邮箱</dt>
                        <dd class="mt-0.5 break-all"><a href="{{ $mailto }}" class="font-semibold text-sky-700 hover:underline">{{ $contactMessage->email }}</a></dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">来源</dt>
                        <dd class="mt-0.5 font-semibold text-slate-800">{{ $contactMessage->sourceLabel() }}</dd>
                    </div>
                    @if ($contactMessage->product)
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">询问商品</dt>
                            <dd class="mt-0.5">
                                @can('view', $contactMessage->product)
                                    <a href="{{ route('admin.products.edit', $contactMessage->product) }}" class="font-semibold text-sky-700 hover:underline">{{ $contactMessage->product->name }}</a>
                                @else
                                    {{ $contactMessage->product->name }}
                                @endcan
                            </dd>
                        </div>
                    @endif
                    @foreach (['company' => '公司', 'phone' => 'WhatsApp / 电话'] as $field => $fieldLabel)
                        @if ($contactMessage->{$field})
                            <div>
                                <dt class="text-[11px] font-bold text-slate-400">{{ $fieldLabel }}</dt>
                                <dd class="mt-0.5 text-slate-700">{{ $contactMessage->{$field} }}</dd>
                            </div>
                        @endif
                    @endforeach
                    @if ($contactMessage->country)
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">国家/地区</dt>
                            <dd class="mt-0.5 text-slate-700">{{ config('countries.'.$contactMessage->country, $contactMessage->country) }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">订单号</dt>
                        <dd class="mt-0.5 font-mono text-slate-700">
                            @if ($order)
                                <a href="{{ route('admin.orders.show', $order) }}" class="font-bold text-sky-700 hover:underline">#{{ $order->number }}</a>
                                <span class="ml-1 font-sans text-[11px] text-slate-400">{{ $order->status->getLabel() }}</span>
                            @else
                                {{ $contactMessage->order_number ?: '—' }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">提交时间</dt>
                        <dd class="mt-0.5 text-slate-700">{{ $contactMessage->created_at?->format('Y-m-d H:i') }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">IP</dt>
                        <dd class="mt-0.5 font-mono text-slate-700">{{ $contactMessage->ip ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] font-bold text-slate-400">浏览器</dt>
                        <dd class="mt-0.5 text-[11px] break-all text-slate-500">{{ $contactMessage->user_agent ?: '—' }}</dd>
                    </div>
                </dl>
            </x-admin.card>
        </div>
    </div>
</x-layouts.admin>
