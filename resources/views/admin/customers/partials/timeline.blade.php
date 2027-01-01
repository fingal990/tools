{{--
    「往来记录」卡片：客户详情页和游客的往来记录页共用。
    $timeline     App\Support\Sales\CustomerTimeline（只含当前管理员能查看的类型）
    $description  卡片标题下的一句说明
    标签是普通链接（?records=quote#records），没有 JS 也能用；有 Alpine 时直接在页面里切换，不重新加载。
--}}
@use('App\Support\Sales\CustomerTimeline')
@php
    $tabs = ['all' => '全部'] + $timeline->types();
    $current = array_key_exists((string) request('records'), $tabs) ? (string) request('records') : 'all';
    $shown = fn (string $type): bool => $current === 'all' || $current === $type;
    $icons = ['inquiry' => 'mail', 'quote' => 'receipt', 'order' => 'cart'];
@endphp
<div id="records" class="scroll-mt-6" x-data="{ tab: @js($current) }">
    <x-admin.card title="往来记录" :description="$description" :padding="false">
        <x-slot:actions>
            <nav class="flex flex-wrap items-center gap-1.5" aria-label="往来记录分类">
                @foreach ($tabs as $key => $label)
                    <a href="{{ request()->fullUrlWithQuery(['records' => $key === 'all' ? null : $key]) }}#records" data-records-tab="{{ $key }}"
                       @click.prevent="tab = @js($key)" @if ($current === $key) aria-current="true" @endif :aria-current="tab === @js($key) ? 'true' : null"
                       @class([
                           'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold transition',
                           'bg-slate-900 text-white shadow-sm' => $current === $key,
                           'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' => $current !== $key,
                       ])
                       :class="{ 'bg-slate-900 text-white shadow-sm': tab === @js($key), 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50': tab !== @js($key) }">
                        {{ $label }}
                        <span @class(['rounded-full px-1.5 font-mono text-[10px]', 'bg-white/20' => $current === $key, 'bg-slate-100 text-slate-500' => $current !== $key])
                              :class="{ 'bg-white/20': tab === @js($key), 'bg-slate-100 text-slate-500': tab !== @js($key) }">{{ $key === 'all' ? $timeline->count() : $timeline->count($key) }}</span>
                    </a>
                @endforeach
            </nav>
        </x-slot:actions>

        @foreach (array_keys($timeline->types()) as $type)
            @if ($timeline->isCut($type))
                <p data-records-cut="{{ $type }}" x-show="tab === 'all' || tab === @js($type)" @unless ($shown($type)) style="display: none" @endunless
                   class="border-b border-amber-100 bg-amber-50/60 px-6 py-2.5 text-[12px] text-amber-800">
                    {{ $timeline->noun($type) }}只显示最近 {{ CustomerTimeline::LIMIT }} 条（共 {{ $timeline->count($type) }} 条），<a href="{{ $timeline->listUrl($type) }}" class="font-bold underline hover:text-amber-900">在{{ $timeline->noun($type) }}列表里按邮箱查看全部</a>。
                </p>
            @endif
        @endforeach

        @if ($timeline->count() === 0)
            <p class="px-6 py-10 text-center text-[13px] text-slate-400">还没有往来记录。</p>
        @else
            @foreach (array_keys($timeline->types()) as $type)
                @if ($timeline->count($type) === 0)
                    <p x-show="tab === @js($type)" @unless ($current === $type) style="display: none" @endunless class="px-6 py-10 text-center text-[13px] text-slate-400">还没有{{ $timeline->noun($type) }}。</p>
                @endif
            @endforeach

            <ol class="divide-y divide-slate-100">
                @foreach ($timeline->entries() as $entry)
                    <li data-record="{{ $entry->type }}" x-show="tab === 'all' || tab === @js($entry->type)" @unless ($shown($entry->type)) style="display: none" @endunless>
                        <a href="{{ $entry->url }}" class="flex items-start gap-3 px-4 py-3.5 transition hover:bg-slate-50 sm:px-6">
                            <span class="mt-0.5 hidden h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 sm:flex">
                                <x-admin.icon :name="$icons[$entry->type]" class="h-4 w-4" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-[11px] font-bold text-slate-400">{{ $timeline->noun($entry->type) }}</span>
                                    <span class="text-[13px] font-bold break-words text-sky-700">{{ $entry->title }}</span>
                                    <x-admin.badge :color="$entry->statusColor">{{ $entry->statusLabel }}</x-admin.badge>
                                </span>
                                @if ($entry->detail)
                                    <span class="mt-0.5 block truncate text-[12px] text-slate-500">{{ $entry->detail }}</span>
                                @endif
                                @if ($entry->assignee)
                                    <span class="mt-0.5 block text-[11px] text-slate-400">负责人：{{ $entry->assignee }}</span>
                                @endif
                            </span>
                            <span class="shrink-0 text-right">
                                @if ($entry->amount)
                                    <span class="block font-mono text-[13px] font-bold text-slate-900">{{ $entry->amount }}</span>
                                @endif
                                <span class="block text-[11px] whitespace-nowrap text-slate-400">{{ $entry->at?->format('Y-m-d H:i') }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-admin.card>
</div>
