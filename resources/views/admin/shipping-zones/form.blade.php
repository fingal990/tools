@php
    $editing = $zone->exists;
    $readonly = $zone->exists && ! auth('admin')->user()->can('update', $zone);
    $canDelete = $editing && auth('admin')->user()->can('delete', $zone);
@endphp
<x-layouts.admin :title="$editing ? '编辑运费区域' : '新增运费区域'">
    <form method="POST" action="{{ $editing ? route('admin.shipping-zones.update', $zone) : route('admin.shipping-zones.store') }}" class="w-full space-y-6"
          x-data="{ restOfWorld: @js((bool) old('is_rest_of_world', $zone->is_rest_of_world)) }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑运费区域：'.$zone->name : '新增运费区域'" :back="route('admin.shipping-zones.index')"
                             description="顾客结账时，系统按收货国家/地区找到所在的运费区域，再列出这个区域里启用的配送方式让顾客选。" />

        <fieldset @disabled($readonly) class="min-w-0">
            <x-admin.settings-panel title="运费区域">
                <x-admin.settings-group number="1" title="区域名称和优先级">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="name" label="区域名称" :value="$zone->name" required maxlength="255" placeholder="例如：北美" hint="只在后台显示，方便你区分不同的区域。" />
                        <x-admin.input name="sort_order" label="匹配优先级" type="number" min="0" :value="$zone->sort_order" hint="同一国家出现在多个区域时，优先匹配数字更小的区域。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="包含的国家/地区" description="一个国家/地区既在某个区域的列表里、又被兜底区域覆盖时，按列出它的那个区域计算运费。">
                    <div class="grid gap-5">
                        <div @change="if ($event.target.name === 'is_rest_of_world' && $event.target.type === 'checkbox') restOfWorld = $event.target.checked">
                            <x-admin.switch name="is_rest_of_world" label="覆盖其他所有国家/地区" hint="作为兜底区域，匹配没有被其他区域包含的国家/地区。" :checked="(bool) $zone->is_rest_of_world" />
                        </div>
                        <div x-show="!restOfWorld" x-cloak>
                            <x-admin.combobox name="countries" label="包含国家/地区" :options="config('countries')" :value="$zone->countries ?? []" multiple placeholder="选择国家/地区" />
                        </div>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="配送方式" description="运费 = 基础运费 + 每公斤加收 × 公斤数（不足 1 公斤按 1 公斤算）；订单小计达到免邮门槛时免运费。区域里至少要启用一种配送方式，否则这些国家/地区的顾客结账时没有配送方式可选。">
                    <x-admin.repeater name="methods" :rows="$methodRows" :blank="$blankMethod" add-label="添加配送方式" title="row.name || '新配送方式'">
                        <div class="grid gap-4 md:grid-cols-3">
                            <div>
                                <label class="adm-label">方式名称 <span class="text-rose-500">*</span></label>
                                <input type="text" class="adm-input" :name="field(index, 'name')" x-model="row.name" maxlength="255" placeholder="Standard" required>
                                <p class="adm-error" x-show="error(index, 'name')" x-text="error(index, 'name')"></p>
                            </div>
                            <div>
                                <label class="adm-label">预计时效</label>
                                <input type="text" class="adm-input" :name="field(index, 'description')" x-model="row.description" maxlength="255" placeholder="5-10 个工作日">
                                <p class="adm-error" x-show="error(index, 'description')" x-text="error(index, 'description')"></p>
                            </div>
                            <div class="flex items-end pb-2">
                                <input type="hidden" :name="field(index, 'is_active')" value="0">
                                <label class="flex cursor-pointer items-center gap-2 text-[13px] font-bold text-slate-700">
                                    <input type="checkbox" class="h-4 w-4" :name="field(index, 'is_active')" value="1" x-model="row.is_active"> 启用
                                </label>
                            </div>
                            @foreach (['base_price' => ['基础运费', true], 'price_per_kg' => ['每公斤加收', true], 'free_over' => ['满额免邮门槛', false]] as $key => [$label, $required])
                                <div>
                                    <label class="adm-label">{{ $label }} @if ($required)<span class="text-rose-500">*</span>@endif</label>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[13px] font-semibold text-slate-400">$</span>
                                        <input type="number" min="0" step="0.01" inputmode="decimal" class="adm-input pl-7" :name="field(index, '{{ $key }}')" x-model="row.{{ $key }}" @if ($required) required @else placeholder="不免邮" @endif>
                                    </div>
                                    <p class="adm-error" x-show="error(index, '{{ $key }}')" x-text="error(index, '{{ $key }}')"></p>
                                </div>
                            @endforeach
                        </div>
                    </x-admin.repeater>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加运费区域'" :cancel="route('admin.shipping-zones.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-zone' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-zone" :action="route('admin.shipping-zones.destroy', $zone)" title="删除运费区域"
                             message="删除这个区域和它的全部配送方式。" />
    @endif
</x-layouts.admin>
