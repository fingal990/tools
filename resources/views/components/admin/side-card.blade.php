{{--
    编辑页侧栏的卡片（放在 x-admin.edit-page 的 aside 插槽里）。
    <x-admin.side-card title="下属子分类" badge="3 个" :links="[['LED 租赁屏', route('admin.categories.edit', $child)], …]"> 其他内容 </x-admin.side-card>
    title     标题（h2）
    badge     标题右边的灰色计数标签，可不传
    links     [[文字, 网址], …]：每行一个链接，右边带箭头；后台以外的网址（前台页面）在新标签页打开
    variant   default：白底卡片；muted：浅灰底、标题前有地球图标，用于「前台直达链接」
    插槽      链接上面的其他内容（说明文字等）；footer 插槽：链接下面的内容（例如「添加子分类」按钮）
--}}
@props(['title', 'badge' => null, 'links' => [], 'variant' => 'default'])
@php
    $muted = match ($variant) {
        'default' => false,
        'muted' => true,
    };
    $adminUrl = url('admin');
@endphp
<section {{ $attributes->class($muted ? 'space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs' : 'adm-card space-y-4 p-5') }}>
    <div @class(['flex items-center justify-between gap-2', 'border-b border-slate-100 pb-3' => ! $muted])>
        @if ($muted)
            <h2 class="flex items-center gap-1.5 font-bold text-slate-800"><x-admin.icon name="globe" class="h-4 w-4 text-sky-600" /> {{ $title }}</h2>
        @else
            <h2 class="text-xs font-extrabold tracking-wider text-slate-900 uppercase">{{ $title }}</h2>
        @endif
        @if ($badge !== null && $badge !== '')
            <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 font-mono text-xs font-extrabold text-slate-700">{{ $badge }}</span>
        @endif
    </div>
    @if ($slot->hasActualContent())
        <div class="space-y-2.5 text-xs text-slate-600">{{ $slot }}</div>
    @endif
    @if (count($links) > 0)
        <div @class(['space-y-2 text-[11px]' => $muted, 'space-y-1.5' => ! $muted])>
            @foreach ($links as [$text, $url])
                <a href="{{ $url }}" @unless (str_starts_with($url, $adminUrl)) target="_blank" rel="noopener" @endunless
                   @class([
                       'flex items-center justify-between gap-2 transition',
                       'font-medium text-slate-600 hover:text-sky-600' => $muted,
                       'rounded-lg border border-slate-100 bg-slate-50 px-2.5 py-2 text-xs font-semibold text-slate-700 hover:border-sky-200 hover:bg-sky-50 hover:text-sky-700' => ! $muted,
                   ])>
                    <span class="min-w-0 truncate">{{ $text }}</span>
                    <x-admin.icon name="arrow-right" class="h-3 w-3 shrink-0 text-slate-400" />
                </a>
            @endforeach
        </div>
    @endif
    {{ $footer ?? '' }}
</section>
