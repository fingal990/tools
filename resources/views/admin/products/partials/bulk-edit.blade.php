{{-- 批量设置弹窗：只修改勾选了「修改」的项目。放在商品列表的 adminBulk 作用域里，selected 是选中的商品 ID。 --}}
@php
    $bag = $errors->getBag('bulk');
    $applied = (array) old('apply', []);
    $oldCount = count((array) old('ids', []));
@endphp
<x-admin.modal name="bulk-edit" title="批量设置商品" :show="$bag->any()" width="max-w-2xl"
               description="勾选要修改的项目，其余保持不变。LED 参数会写入每个商品的参数表。">
    <form method="POST" action="{{ route('admin.products.bulk-update') }}" class="space-y-4" id="bulk-edit-form"
          x-data="{ templateOn: @js(in_array('spec_template_id', $applied, true)), confirmed: false }"
          @submit="if (templateOn && ! confirmed) { $event.preventDefault(); $store.confirm.ask({ title: '批量更换参数模板', message: '选中商品里新模板用不到的数据会被清除：LED 核心参数（模板不用时）、报价配套清单（模板不用时）和不属于新模板的参数值。附加参数和参数备注保留。', confirmText: '清除并更换', danger: true }).then((ok) => { if (ok) { confirmed = true; $el.requestSubmit(); } }) }">
        @csrf
        <template x-for="id in selected" :key="id">
            <input type="hidden" name="ids[]" :value="id">
        </template>
        {{-- 校验失败返回时列表的勾选已经清空，沿用上次提交的商品 --}}
        @foreach ((array) old('ids', []) as $oldId)
            <input type="hidden" name="ids[]" value="{{ (int) $oldId }}" :disabled="selected.length > 0">
        @endforeach

        @if ($bag->any())
            <p class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-[13px] text-rose-700" role="alert">{{ $bag->first() }}</p>
        @endif

        @php
            $fields = [
                'stock_status' => ['库存状态', 'select', \App\Enums\StockStatus::options()],
                'lead_time' => ['交期说明', 'text', 'Ships within 15 days'],
                'is_active' => ['上架状态', 'select', ['1' => '上架（前台显示）', '0' => '下架']],
                'pixel_pitch' => ['点间距（mm）', 'number', '3.91'],
                'cabinet_width' => ['箱体宽度（mm）', 'number', '500'],
                'cabinet_height' => ['箱体高度（mm）', 'number', '500'],
                'encapsulation' => ['封装工艺', 'select', array_combine(\App\Models\ProductSpec::ENCAPSULATIONS, \App\Models\ProductSpec::ENCAPSULATIONS)],
                'environment' => ['使用环境', 'select', ['indoor' => '室内 Indoor', 'outdoor' => '室外 Outdoor']],
                'price_tiers' => ['阶梯价格', 'text', '1:155;10:149;50:139'],
            ];
        @endphp

        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200">
            <div class="grid items-center gap-3 px-4 py-3 sm:grid-cols-[150px_1fr]">
                <label class="flex items-center gap-2 text-[13px] font-bold text-slate-700">
                    <input type="checkbox" name="apply[]" value="spec_template_id" x-model="templateOn"> 参数模板
                </label>
                <div :class="templateOn ? '' : 'opacity-40'">
                    <select name="spec_template_id" class="adm-input" :disabled="! templateOn" aria-label="参数模板">
                        @foreach ($specTemplates as $value => $text)
                            <option value="{{ $value }}" @selected((string) old('spec_template_id') === (string) $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                    <p class="adm-hint">会清除新模板用不到的数据（LED 核心参数、报价配套、别的模板的参数值），保存前再确认一次。</p>
                    @if ($bag->has('spec_template_id'))
                        <p class="adm-error">{{ $bag->first('spec_template_id') }}</p>
                    @endif
                </div>
            </div>
            @foreach ($fields as $field => [$label, $type, $extra])
                <div class="grid items-center gap-3 px-4 py-3 sm:grid-cols-[150px_1fr]" x-data="{ on: @js(in_array($field, $applied, true)) }">
                    <label class="flex items-center gap-2 text-[13px] font-bold text-slate-700">
                        <input type="checkbox" name="apply[]" value="{{ $field }}" x-model="on"> {{ $label }}
                    </label>
                    <div :class="on ? '' : 'opacity-40'">
                        @if ($type === 'select')
                            <select name="{{ $field }}" class="adm-input" :disabled="!on" aria-label="{{ $label }}">
                                @foreach ($extra as $value => $text)
                                    <option value="{{ $value }}" @selected((string) old($field) === (string) $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="{{ $type }}" name="{{ $field }}" value="{{ old($field) }}" placeholder="{{ $extra }}" class="adm-input {{ $field === 'price_tiers' ? 'font-mono' : '' }}"
                                   :disabled="!on" aria-label="{{ $label }}" @if ($type === 'number') step="any" min="0" @endif>
                        @endif
                        @if ($field === 'price_tiers')
                            <p class="adm-hint">格式「起订数量:单价」，用分号分隔，例如 1:155;10:149。会替换选中商品原有的阶梯价；留空表示清除阶梯价。</p>
                        @endif
                        @if ($bag->has($field))
                            <p class="adm-error">{{ $bag->first($field) }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'bulk-edit')">取消</button>
        <button type="submit" form="bulk-edit-form" class="adm-btn adm-btn-primary" :disabled="selected.length === 0 && {{ $oldCount }} === 0">
            应用到 <span x-text="selected.length || {{ $oldCount }}"></span> 个商品
        </button>
    </x-slot:footer>
</x-admin.modal>
