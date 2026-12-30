{{--
    设置页里的一组字段：浅灰底的内嵌卡片，标题前带序号。放在 x-admin.settings-panel 里面。
    <x-admin.settings-group number="1" title="Logo 与网站图标" description="..."> <x-slot:actions>...</x-slot:actions> 字段 </x-admin.settings-group>
--}}
@props(['number' => null, 'title', 'description' => null])
<section {{ $attributes->class(['rounded-2xl border border-slate-200/80 bg-slate-50/70 p-5 sm:p-6']) }}>
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h3 class="text-[13px] font-extrabold text-slate-800">
                @if ($number)<span class="tabular-nums">{{ $number }}.</span>@endif
                {{ $title }}
            </h3>
            @if ($description)
                <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $description }}</p>
            @endif
        </div>
        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
    {{ $slot }}
</section>
