{{--
    列表上方的搜索 + 筛选（GET 表单）。插槽里的下拉框加 onchange="this.form.submit()" 即可选择后自动筛选。
    keep：需要保留的其他查询参数（例如当前标签页 status）。
    resetKeep：「重置」时保留的参数，默认同 keep（插槽里的下拉框也管着某个标签页的参数时用）。
--}}
@props(['placeholder' => '搜索…', 'search' => true, 'keep' => [], 'filters' => [], 'resetKeep' => null])
@php
    $active = request()->filled('q') || collect($filters)->contains(fn ($f) => request()->filled($f));
    $resetParams = collect($resetKeep ?? $keep)->mapWithKeys(fn ($k) => [$k => request($k)])->filter()->all();
@endphp
<form method="GET" action="{{ url()->current() }}" {{ $attributes->class(['adm-card flex flex-wrap items-center gap-2.5 p-4']) }}>
    @foreach ($keep as $param)
        @if (request()->filled($param))
            <input type="hidden" name="{{ $param }}" value="{{ request($param) }}">
        @endif
    @endforeach
    @if (request()->filled('sort'))
        <input type="hidden" name="sort" value="{{ request('sort') }}">
        <input type="hidden" name="dir" value="{{ request('dir') }}">
    @endif

    @if ($search)
        <div class="relative min-w-[220px] flex-1">
            <span class="absolute top-1/2 left-3 -translate-y-1/2 text-slate-400"><x-admin.icon name="search" class="h-4 w-4" /></span>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" aria-label="搜索"
                   class="adm-input bg-slate-50 py-2.5 pl-9 focus:bg-white">
        </div>
    @endif

    {{ $slot }}

    <button type="submit" class="adm-btn adm-btn-dark">筛选</button>
    @if ($active)
        <a href="{{ url()->current().($resetParams ? '?'.http_build_query($resetParams) : '') }}" class="px-1 text-xs font-semibold text-slate-500 hover:text-slate-800">重置</a>
    @endif
</form>
