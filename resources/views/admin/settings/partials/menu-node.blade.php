{{-- 店铺设置 → 导航菜单 的只读预览：一个菜单项和它的子项。 --}}
@php($hidden = $node['hidden'] ?? null)
@php($compact ??= false)
<li>
    <div @class([
        'flex items-center justify-between gap-3 rounded-lg px-3 py-1.5',
        'bg-white ring-1 ring-slate-200/80' => $depth === 0,
        'text-slate-400' => $hidden,
    ]) style="margin-left: {{ $depth * ($compact ? 1 : 1.5) }}rem">
        <span class="flex min-w-0 items-center gap-2">
            @if ($depth > 0)
                <span class="text-slate-300" aria-hidden="true">└</span>
            @endif
            <span @class(['truncate', 'font-bold text-slate-800' => $depth === 0 && ! $hidden, 'line-through' => $hidden])>{{ $node['label'] }}</span>
            @if ($node['new_tab'])
                <x-admin.icon name="external" class="h-3 w-3 shrink-0 text-slate-400" />
            @endif
            @if ($depth === 0 && ($node['dropdown'] ?? 'list') === 'mega')
                <x-admin.badge color="info">分类大菜单</x-admin.badge>
            @endif
            @if ($node['auto'] ?? false)
                <x-admin.badge color="primary">自动显示分类</x-admin.badge>
            @endif
        </span>
        <span class="flex shrink-0 items-center gap-2">
            @if ($node['url'] && ! $compact)
                <span class="hidden max-w-56 truncate font-mono text-[11px] text-slate-400 sm:inline">{{ parse_url($node['url'], PHP_URL_HOST) === request()->getHost() ? (parse_url($node['url'], PHP_URL_PATH) ?: '/') : $node['url'] }}</span>
            @endif
            @if ($hidden)
                <x-admin.badge color="warning">{{ $hidden }}</x-admin.badge>
            @endif
        </span>
    </div>

    @if ($node['children'] !== [])
        <ul class="mt-1 space-y-1">
            @foreach ($node['children'] as $child)
                @include('admin.settings.partials.menu-node', ['node' => $child, 'depth' => $depth + 1, 'compact' => $compact])
            @endforeach
        </ul>
    @endif
</li>
