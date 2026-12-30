@php
    $s = $screen->summary;
    $mailto = $quote->email ? 'mailto:'.$quote->email.'?subject='.rawurlencode('Re: '.config('app.name').' quotation '.$quote->number) : null;
    $whatsapp = $quote->phone ? preg_replace('/\D+/', '', $quote->phone) : null;
    $canUpdate = auth('admin')->user()->can('update', $quote);
@endphp
<x-layouts.admin title="报价单">
    <div class="w-full space-y-6">
        <x-admin.page-header :title="'报价单 '.$quote->number" :back="route('admin.quotes.index')"
                             :description="$quote->isSubmitted()
                                 ? '顾客已提交询盘。先用邮件回复顾客'.($canUpdate ? '，跟进后在「跟进」里改状态。' : '。')
                                 : '顾客只生成了报价单，还没有提交询盘，所以没有联系方式。'">
            <x-slot:actions>
                @can('delete', $quote)
                    <x-admin.delete-button :action="route('admin.quotes.destroy', $quote)" title="删除报价单" message="删除后顾客的报价链接也会失效。" label="删除" />
                @endcan
                <a href="{{ route('admin.quotes.pdf', $quote) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="doc" class="h-4 w-4" /> PDF</a>
                <a href="{{ route('quotes.show', $quote) }}" target="_blank" rel="noopener" class="adm-btn adm-btn-secondary"><x-admin.icon name="external" class="h-4 w-4" /> 顾客页面</a>
                @if ($mailto)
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

            <div class="space-y-6">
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
                    <p class="mt-4 border-t border-slate-100 pt-3 text-[11px] text-slate-400">生成于 {{ $quote->created_at?->format('Y-m-d H:i') }} · IP {{ $quote->ip ?: '—' }}</p>
                </x-admin.card>

                <x-admin.card title="跟进">
                    <form method="POST" action="{{ route('admin.quotes.update', $quote) }}" class="space-y-4">
                        @csrf
                        @method('PATCH')
                        <fieldset @disabled(! $canUpdate) class="space-y-4">
                            <x-admin.select name="status" label="状态" :value="$quote->status->value" required
                                            :options="collect(App\Enums\QuoteStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" />
                            <x-admin.textarea name="admin_note" label="内部备注" :value="$quote->admin_note" rows="4" maxlength="5000" hint="只在后台显示，顾客看不到。" />
                            @if ($canUpdate)
                                <button type="submit" class="adm-btn adm-btn-secondary w-full">保存</button>
                            @endif
                        </fieldset>
                    </form>
                </x-admin.card>
            </div>
        </div>
    </div>
</x-layouts.admin>
