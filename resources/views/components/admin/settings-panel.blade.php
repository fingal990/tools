{{--
    设置页一个标签的内容：一张大白卡片，顶部是标题和说明，下面是编号的字段分组（x-admin.settings-group）。
    <x-admin.settings-panel title="品牌标识与网站图标" description="..."> 分组 </x-admin.settings-panel>
--}}
@props(['title', 'description' => null])
<section {{ $attributes->class(['adm-card rounded-3xl']) }}>
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-6 py-6 sm:px-8">
        <div class="min-w-0">
            <h2 class="text-base font-extrabold tracking-tight text-slate-900">{{ $title }}</h2>
            @if ($description)
                <p class="mt-1.5 max-w-4xl text-xs leading-relaxed text-slate-500">{{ $description }}</p>
            @endif
        </div>
        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
    <div class="space-y-5 p-5 sm:p-8">
        {{ $slot }}
    </div>
</section>
