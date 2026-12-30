{{--
    权限表：按菜单分组，每行一个模块，列是查看 / 新增 / 编辑 / 删除，特殊操作放在行尾。
    可以整行、整列勾选；勾选任何权限自动带上「查看」。提交 name[]（权限值）。

    <x-admin.permission-matrix :selected="$role->permissions" :grantable="$grantable" :presets="$presets" />
    readonly：只看（超级管理员角色、账号详情、表单预览）。
--}}
@props(['name' => 'permissions', 'selected' => [], 'readonly' => false, 'grantable' => null, 'presets' => [], 'compact' => false])
@php
    $groups = \App\Enums\AdminPermission::groups();
    $crudLabels = ['view' => '查看', 'create' => '新增', 'update' => '编辑', 'delete' => '删除'];
    $modules = collect($groups)->flatMap(fn ($g) => $g['modules'])->map(fn ($m) => [
        'key' => $m['key'],
        'crud' => $m['crud'],
        'values' => array_values(array_filter([...array_values($m['crud']), ...array_column($m['extra'], 'value')])),
    ])->values()->all();
    $total = collect($modules)->sum(fn ($m) => count($m['values']));
@endphp
<div x-data="adminPermissionMatrix({ selected: @js(array_values($selected)), modules: @js($modules), grantable: @js($grantable === null ? null : array_values($grantable)), readonly: @js((bool) $readonly), presets: @js((object) $presets) })"
     {{ $attributes->class(['space-y-4']) }}>
    @unless ($readonly)
        <template x-for="value in selected" :key="value">
            <input type="hidden" name="{{ $name }}[]" :value="value">
        </template>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
            <div class="text-[13px] text-slate-600">已选 <strong class="font-mono text-slate-900" x-text="count">{{ count($selected) }}</strong> / 共 {{ $total }} 项权限</div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($presets)
                    <select x-model="copyFrom" @change="applyPreset()" class="adm-input w-auto py-1.5 text-xs" aria-label="从已有角色复制">
                        <option value="">从已有角色复制…</option>
                        @foreach ($presets as $label => $values)
                            <option value="{{ $label }}">{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                <button type="button" class="adm-btn adm-btn-secondary adm-btn-sm" @click="selectAll()">全部勾选</button>
                <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" @click="clearAll()">全部清空</button>
            </div>
        </div>
    @endunless

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full min-w-[720px] text-[13px]">
            <thead class="bg-slate-50 text-[12px] text-slate-500">
                <tr>
                    <th class="px-4 py-2.5 text-left font-bold">模块</th>
                    @foreach ($crudLabels as $action => $label)
                        <th class="w-20 px-2 py-2.5 text-center font-bold">
                            @if ($readonly)
                                {{ $label }}
                            @else
                                <button type="button" class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 transition hover:bg-white hover:text-slate-900"
                                        @click="toggleColumn('{{ $action }}')" title="整列勾选或取消：{{ $label }}"
                                        :class="columnFull('{{ $action }}') && 'text-sky-700'">
                                    {{ $label }}
                                    <x-admin.icon name="check" class="h-3 w-3" stroke="2.6" x-show="columnFull('{{ $action }}')" />
                                </button>
                            @endif
                        </th>
                    @endforeach
                    <th class="px-4 py-2.5 text-left font-bold">特殊操作</th>
                    @unless ($readonly)
                        <th class="w-16 px-2 py-2.5 text-center font-bold">整行</th>
                    @endunless
                </tr>
            </thead>
            @foreach ($groups as $group)
                <tbody class="border-t border-slate-200">
                    <tr class="bg-slate-50/60">
                        <td colspan="{{ $readonly ? 6 : 7 }}" class="px-4 py-1.5 text-[11px] font-bold tracking-wider text-slate-400 uppercase">{{ $group['title'] }}</td>
                    </tr>
                    @foreach ($group['modules'] as $module)
                        <tr class="border-t border-slate-100 transition hover:bg-sky-50/30" :class="rowFull('{{ $module['key'] }}') ? 'bg-sky-50/40' : ''">
                            <td class="px-4 py-2.5 font-semibold text-slate-800">
                                <span class="inline-flex items-center gap-2">
                                    <span class="h-1.5 w-1.5 rounded-full" :class="rowFull('{{ $module['key'] }}') ? 'bg-sky-500' : (rowPartial('{{ $module['key'] }}') ? 'bg-amber-400' : 'bg-slate-200')"></span>
                                    {{ $module['label'] }}
                                </span>
                            </td>
                            @foreach ($crudLabels as $action => $label)
                                <td class="px-2 py-2.5 text-center">
                                    @if ($value = $module['crud'][$action])
                                        <input type="checkbox" class="h-4 w-4" :checked="has('{{ $value }}')" @change="toggle('{{ $value }}')"
                                               @checked(in_array($value, $selected, true))
                                               :disabled="!canChange('{{ $value }}')" aria-label="{{ $module['label'] }} · {{ $label }}">
                                    @else
                                        <span class="text-slate-200" aria-hidden="true">—</span>
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-4 py-2">
                                <div class="flex flex-wrap gap-1.5">
                                    @forelse ($module['extra'] as $extra)
                                        <label class="inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 text-[12px] transition"
                                               :class="[has('{{ $extra['value'] }}') ? 'border-sky-300 bg-sky-50 text-sky-800' : 'border-slate-200 text-slate-500', canChange('{{ $extra['value'] }}') ? 'cursor-pointer hover:border-sky-300' : 'cursor-not-allowed opacity-70']">
                                            <input type="checkbox" class="h-3.5 w-3.5" :checked="has('{{ $extra['value'] }}')" @change="toggle('{{ $extra['value'] }}')"
                                                   @checked(in_array($extra['value'], $selected, true))
                                                   :disabled="!canChange('{{ $extra['value'] }}')">
                                            {{ $extra['label'] }}
                                        </label>
                                    @empty
                                        <span class="text-slate-200" aria-hidden="true">—</span>
                                    @endforelse
                                </div>
                            </td>
                            @unless ($readonly)
                                <td class="px-2 py-2.5 text-center">
                                    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" @click="toggleRow('{{ $module['key'] }}')"
                                            x-text="rowFull('{{ $module['key'] }}') ? '取消' : '全选'" :disabled="rowChangeable('{{ $module['key'] }}').length === 0">全选</button>
                                </td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
    @if ($grantable !== null && ! $readonly)
        <p class="adm-hint">灰色的权限你自己没有，不能授予别人。</p>
    @endif
</div>
