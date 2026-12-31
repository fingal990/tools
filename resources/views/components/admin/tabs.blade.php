{{--
    列表标签页（例如订单状态）。:tabs="['all' => ['全部', 12], 'paid' => ['待发货', 3]]" param="tab"
    default 的标签不带参数；current 指定高亮哪个标签（不传时看网址里的参数）；aria-label 默认「筛选」。
--}}
@props(['tabs', 'param' => 'tab', 'default' => 'all', 'current' => null])
@php
    $current = (string) ($current ?? request($param, $default));
@endphp
<nav {{ $attributes->class(['flex flex-wrap items-center gap-1.5'])->merge(['aria-label' => '筛选']) }}>
    @foreach ($tabs as $key => [$label, $count])
        @php
            $on = $current === (string) $key;
            $url = request()->fullUrlWithQuery([$param => $key === $default ? null : $key, 'page' => null]);
        @endphp
        <a href="{{ $url }}" @if ($on) aria-current="page" @endif
           @class([
               'inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold transition',
               'bg-slate-900 text-white shadow-sm' => $on,
               'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50' => ! $on,
           ])>
            {{ $label }}
            @if ($count !== null)
                <span @class(['rounded-full px-1.5 font-mono text-[10px]', 'bg-white/20' => $on, 'bg-slate-100 text-slate-500' => ! $on])>{{ $count }}</span>
            @endif
        </a>
    @endforeach
</nav>
