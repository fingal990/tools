{{--
    员工与权限的公共页头：统计卡片 + 「员工账号 / 角色与权限」标签。
    @include('admin.admins.partials.header', ['active' => 'admins' | 'roles'])
--}}
@php
    $me = auth('admin')->user();
    $staff = App\Models\Admin::query()->count();
    $active = $active ?? 'admins';
    $enabled = App\Models\Admin::query()->where('is_active', true)->count();
    $secured = App\Models\Admin::query()->whereNotNull('two_factor_secret')->whereNotNull('two_factor_confirmed_at')->count();
    $roleCount = App\Models\Role::query()->count();
    $customRoles = App\Models\Role::query()->where('is_system', false)->count();

    $stats = [
        ['label' => '员工总数', 'value' => $staff, 'hint' => '全部后台账号', 'icon' => 'users', 'tint' => 'bg-sky-50 text-sky-600 ring-sky-100'],
        ['label' => '启用中', 'value' => $enabled, 'hint' => $staff - $enabled > 0 ? ($staff - $enabled).' 个已停用' : '没有停用的账号', 'icon' => 'check-circle', 'tint' => 'bg-emerald-50 text-emerald-600 ring-emerald-100'],
        ['label' => '已开启两步验证', 'value' => $secured, 'hint' => $staff > 0 ? '占 '.round($secured / $staff * 100).'%' : '—', 'icon' => 'lock', 'tint' => 'bg-indigo-50 text-indigo-600 ring-indigo-100'],
        ['label' => '角色数', 'value' => $roleCount, 'hint' => '其中 '.$customRoles.' 个可配置', 'icon' => 'shield', 'tint' => 'bg-amber-50 text-amber-600 ring-amber-100'],
    ];

    $tabs = array_filter([
        'admins' => $me->can('viewAny', App\Models\Admin::class) ? ['label' => '员工账号', 'icon' => 'user', 'url' => route('admin.admins.index'), 'count' => $staff] : null,
        'roles' => $me->can('viewAny', App\Models\Role::class) ? ['label' => '角色与权限', 'icon' => 'shield', 'url' => route('admin.roles.index'), 'count' => $roleCount] : null,
    ]);
@endphp
<div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
    @foreach ($stats as $stat)
        <div class="adm-card flex items-center justify-between gap-3 px-5 py-4">
            <div class="min-w-0">
                <div class="text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $stat['label'] }}</div>
                <div class="mt-0.5 text-2xl font-extrabold tracking-tight text-slate-900">{{ $stat['value'] }}</div>
                <div class="mt-0.5 truncate text-[11px] text-slate-500">{{ $stat['hint'] }}</div>
            </div>
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ring-1 {{ $stat['tint'] }}"><x-admin.icon :name="$stat['icon']" class="h-5 w-5" /></div>
        </div>
    @endforeach
</div>

@if (count($tabs) > 1)
    <nav class="adm-card flex flex-wrap gap-2 p-3" aria-label="员工与权限">
        @foreach ($tabs as $key => $tab)
            <a href="{{ $tab['url'] }}" @if ($active === $key) aria-current="page" @endif
               @class([
                   'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition',
                   'bg-slate-900 text-white shadow-sm' => $active === $key,
                   'bg-slate-100 text-slate-600 hover:bg-slate-200' => $active !== $key,
               ])>
                <x-admin.icon :name="$tab['icon']" class="h-4 w-4" />
                {{ $tab['label'] }}
                <span @class(['rounded-full px-1.5 py-0.5 font-mono text-[10px]', 'bg-white/20' => $active === $key, 'bg-white text-slate-500' => $active !== $key])>{{ $tab['count'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
