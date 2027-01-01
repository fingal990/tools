@use('App\Enums\InquiryStatus')
@php
    $canUpdate = auth('admin')->user()->can('update', $contactMessage);
    $subject = 'Re: '.config('app.name').($contactMessage->product ? ' - '.$contactMessage->product->name : '').($contactMessage->order_number ? ' #'.$contactMessage->order_number : '');
    $mailto = 'mailto:'.$contactMessage->email.'?subject='.rawurlencode($subject);
@endphp
<x-layouts.admin title="询盘管理">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="'询盘：'.$contactMessage->name" :back="route('admin.contact-messages.index')"
                             :description="$canUpdate ? '在「回复客户」里给顾客发邮件，发出后新询盘自动改成「跟进中」；回复和其他跟进都记在「跟进记录」里。' : null">
            <x-slot:actions>
                @can('delete', $contactMessage)
                    <x-admin.delete-button :action="route('admin.contact-messages.destroy', $contactMessage)" title="删除询盘" message="删除后无法恢复，附件和跟进记录会一起删除。" label="删除" />
                @endcan
                @if ($reply)
                    <a href="#customer-reply" class="adm-btn adm-btn-primary"><x-admin.icon name="mail" class="h-4 w-4" /> 回复客户</a>
                @else
                    <a href="{{ $mailto }}" class="adm-btn adm-btn-primary"><x-admin.icon name="mail" class="h-4 w-4" /> 用邮件回复</a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="min-w-0 space-y-6">
                <x-admin.card title="询盘内容">
                    <x-slot:actions>
                        <x-admin.badge :color="$contactMessage->status->color()">{{ $contactMessage->status->label() }}</x-admin.badge>
                    </x-slot:actions>
                    <p class="text-[14px] leading-relaxed whitespace-pre-line text-slate-800">{{ $contactMessage->message }}</p>

                    @if ($contactMessage->requirements())
                        <dl class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 text-[13px] sm:grid-cols-2">
                            @foreach ($contactMessage->requirements() as $label => $value)
                                <div>
                                    <dt class="text-[11px] font-bold text-slate-400">{{ $label }}</dt>
                                    <dd class="mt-0.5 font-semibold text-slate-800">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    @if ($contactMessage->attachments->isNotEmpty())
                        <div class="mt-5">
                            <p class="text-[11px] font-bold text-slate-400">附件（{{ $contactMessage->attachments->count() }}）</p>
                            <ul class="mt-2 space-y-2">
                                @foreach ($contactMessage->attachments as $attachment)
                                    <li>
                                        <a href="{{ route('admin.contact-messages.attachment', [$contactMessage, $attachment]) }}" class="flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 text-[13px] transition hover:border-sky-300 hover:bg-sky-50/50">
                                            <x-admin.icon :name="$attachment->isImage() ? 'photo' : 'doc'" class="h-4 w-4 text-slate-400" />
                                            <span class="min-w-0 flex-1 truncate font-semibold text-slate-700">{{ $attachment->original_name }}</span>
                                            <span class="shrink-0 text-[11px] text-slate-400">{{ $attachment->sizeLabel() }}</span>
                                            <x-admin.icon name="download" class="h-4 w-4 text-sky-600" />
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </x-admin.card>

                @if ($reply)
                    <x-admin.customer-reply :action="route('admin.contact-messages.reply', $contactMessage)" :email="$contactMessage->email" :name="$contactMessage->name"
                                            :templates="$reply['templates']" :subject="$reply['subject']" :delivers="$reply['delivers']" />
                @endif
                <x-admin.card title="跟进记录" description="只在后台显示，顾客看不到。回复客户、改状态和指派负责人会自动记下来。">
                    @if ($canUpdate)
                        <form method="POST" action="{{ route('admin.contact-messages.update', $contactMessage) }}" class="mb-6">
                            @csrf
                            @method('PATCH')
                            <x-admin.textarea name="note" label="添加跟进记录" rows="3" maxlength="5000" placeholder="例如：已发报价单，客户下周确认尺寸。" />
                            <div class="mt-3 flex justify-end">
                                <button type="submit" class="adm-btn adm-btn-secondary adm-btn-sm"><x-admin.icon name="plus" class="h-3.5 w-3.5" /> 添加记录</button>
                            </div>
                        </form>
                    @endif

                    <x-admin.follow-up-timeline :notes="$contactMessage->notes" />
                </x-admin.card>
            </div>

            <div class="min-w-0 space-y-6">
                <x-admin.card title="跟进">
                    @if ($canUpdate)
                        <form method="POST" action="{{ route('admin.contact-messages.update', $contactMessage) }}" class="space-y-4">
                            @csrf
                            @method('PATCH')
                            <x-admin.select name="status" label="状态" :options="InquiryStatus::options()" :value="$contactMessage->status->value" />
                            <x-admin.select name="assigned_admin_id" label="负责人" :options="$assignees->pluck('name', 'id')->all()" :value="$contactMessage->assigned_admin_id" placeholder="未分配"
                                            hint="指派给别人时，会发邮件提醒负责人。新询盘会自动轮流分配给打开了「接收新线索」的同事。" />
                            <button type="submit" class="adm-btn adm-btn-secondary w-full">保存</button>
                        </form>
                    @else
                        <dl class="space-y-3 text-[13px]">
                            <div><dt class="text-[11px] font-bold text-slate-400">状态</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $contactMessage->status->label() }}</dd></div>
                            <div><dt class="text-[11px] font-bold text-slate-400">负责人</dt><dd class="mt-0.5 font-semibold text-slate-800">{{ $contactMessage->assignee?->name ?? '未分配' }}</dd></div>
                        </dl>
                    @endif
                    @if ($contactMessage->last_activity_at)
                        <p class="mt-4 text-[11px] text-slate-400">最后跟进：{{ $contactMessage->last_activity_at->format('Y-m-d H:i') }}</p>
                    @endif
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
                    </dl>
                    {{-- 紧跟在邮箱下面：这张卡片很长，放在最后不容易看到 --}}
                    <x-admin.customer-records-link :link="$records" class="mt-3.5" />
                    <dl class="mt-3.5 space-y-3.5 text-[13px]">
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
    </div>
</x-layouts.admin>
