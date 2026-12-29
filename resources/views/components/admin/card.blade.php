{{-- 白色卡片。<x-admin.card title="基本资料" description="..."> <x-slot:actions>...</x-slot:actions> 内容 </x-admin.card> --}}
@props(['title' => null, 'description' => null, 'padding' => true])
<section {{ $attributes->class(['adm-card']) }}>
    @if ($title || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="text-sm font-extrabold text-slate-900">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-0.5 text-xs text-slate-500">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div @class(['p-6' => $padding])>
        {{ $slot }}
    </div>
</section>
