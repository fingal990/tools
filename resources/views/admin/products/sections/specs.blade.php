{{--
    商品表单区块：参数。按商品的参数模板显示：模板参数（按分组）、LED 核心参数（模板打开「LED 核心参数」或没有模板时）、
    附加参数和参数备注（所有商品都有）。需要 $product、$template、$paramValues、$specExtraRows。
--}}
@php
    $spec = $product->spec ?? new \App\Models\ProductSpec;
    $showLed = $template === null || $template->uses_led_specs;
    $groups = $template ? $template->groupedFields() : [];
    $description = match (true) {
        $template === null => '箱体类商品填写点间距和箱体宽高后，可以用在线报价器自动核算。配件类商品可以留空。尺寸单位毫米。',
        $showLed => '按「'.$template->name.'」模板填写。填写点间距和箱体宽高后，可以用在线报价器自动核算。尺寸单位毫米。',
        default => '按「'.$template->name.'」模板填写。参数显示在前台商品页的参数表里。',
    };
@endphp
<x-admin.card id="specs" class="adm-section" title="参数" :description="$description">
    @if ($groups !== [])
        <div class="space-y-6">
            @foreach ($groups as $group => $fields)
                <div>
                    <div class="mb-3 text-[12px] font-extrabold tracking-wide text-slate-500">{{ $group }}</div>
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($fields as $field)
                            @php
                                $fieldName = 'params['.$field->id.']';
                                $fieldLabel = $field->label_zh ? $field->label_zh.' · '.$field->label : $field->label;
                                $fieldValue = $paramValues[$field->id] ?? null;
                            @endphp
                            @if ($field->isSelect())
                                @php($choices = $field->optionList())
                                <x-admin.select :name="$fieldName" :label="$fieldLabel" :options="array_combine($choices, $choices)" :value="$fieldValue" placeholder="未设置" />
                            @elseif ($field->isNumber())
                                <x-admin.input :name="$fieldName" :label="$fieldLabel" type="number" step="any" :value="$fieldValue" :suffix="$field->unit" :placeholder="$field->placeholder" />
                            @else
                                <x-admin.input :name="$fieldName" :label="$fieldLabel" :value="$fieldValue" maxlength="255" :placeholder="$field->placeholder" />
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($showLed)
        <div @class(['mt-8 border-t border-slate-100 pt-6' => $groups !== []])>
            @if ($groups !== [])
                <div class="mb-3 text-[12px] font-extrabold tracking-wide text-slate-500">LED 核心参数 <span class="font-normal text-slate-400">— 在线报价器、点间距筛选和 PDF 报价单用到</span></div>
            @endif
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-admin.input name="spec[pixel_pitch]" label="点间距" type="number" step="0.001" min="0.1" :value="$spec->pitchLabel()" suffix="mm" placeholder="4.81" />
                <x-admin.input name="spec[led_type]" label="灯珠型号" :value="$spec->led_type" maxlength="50" placeholder="SMD2020" />
                <x-admin.select name="spec[encapsulation]" label="封装工艺" :options="array_combine(\App\Models\ProductSpec::ENCAPSULATIONS, \App\Models\ProductSpec::ENCAPSULATIONS)" :value="$spec->encapsulation" placeholder="未设置" />
                <x-admin.select name="spec[environment]" label="使用环境" :options="['indoor' => '室内 Indoor', 'outdoor' => '室外 Outdoor']" :value="$spec->environment" placeholder="未设置" />
                <x-admin.input name="spec[module_width]" label="模组宽度" type="number" min="1" :value="$spec->module_width" suffix="mm" placeholder="250" />
                <x-admin.input name="spec[module_height]" label="模组高度" type="number" min="1" :value="$spec->module_height" suffix="mm" placeholder="250" />
                <x-admin.input name="spec[cabinet_width]" label="箱体宽度" type="number" min="1" :value="$spec->cabinet_width" suffix="mm" placeholder="500" />
                <x-admin.input name="spec[cabinet_height]" label="箱体高度" type="number" min="1" :value="$spec->cabinet_height" suffix="mm" placeholder="500" />
                <x-admin.input name="spec[cabinet_weight]" label="箱体重量" type="number" step="0.01" min="0" :value="$spec->weightLabel()" suffix="kg" placeholder="8" />
                <x-admin.input name="spec[max_power]" label="最大功耗" type="number" min="0" :value="$spec->max_power" suffix="W/㎡" placeholder="640" />
                <x-admin.input name="spec[avg_power]" label="平均功耗" type="number" min="0" :value="$spec->avg_power" suffix="W/㎡" placeholder="200" />
                <x-admin.input name="spec[model]" label="型号（Model No）" :value="$spec->model" maxlength="100" placeholder="ISR-P4.81-500x500" />
                <x-admin.input name="spec[brightness]" label="亮度" :value="$spec->brightness" maxlength="100" placeholder="500-700 cd/sqm, adjustable" wrapper-class="lg:col-span-2" />
                <x-admin.input name="spec[refresh_rate]" label="刷新率" :value="$spec->refresh_rate" maxlength="100" placeholder=">3840 Hz" wrapper-class="lg:col-span-2" />
                <x-admin.input name="spec[ip_rating]" label="防护等级" :value="$spec->ip_rating" maxlength="50" placeholder="IP30" wrapper-class="lg:col-span-2" />
                <x-admin.input name="spec[service_access]" label="维护方式" :value="$spec->service_access" maxlength="150" placeholder="Front service (magnetic modules) or rear service" wrapper-class="lg:col-span-2" />
            </div>
            @if ($spec->moduleResolution() || $spec->cabinetResolution())
                <p class="mt-4 rounded-xl bg-sky-50 px-4 py-2.5 text-xs text-sky-800">
                    自动计算：
                    @if ($r = $spec->moduleResolution()) 模组分辨率 {{ $r[0] }}×{{ $r[1] }} @endif
                    @if ($r = $spec->cabinetResolution()) · 箱体分辨率 {{ $r[0] }}×{{ $r[1] }} @endif
                    @if ($r = $spec->modulesPerCabinet()) · 每箱 {{ $r[0] }}×{{ $r[1] }} 个模组 @endif
                </p>
            @endif
        </div>
    @endif

    <div @class(['mt-6' => $showLed || $groups !== []])>
        <div class="adm-label">附加参数 <span class="font-normal text-slate-400">— 模板里没有的参数，前台参数表里排在最后，例如 材质、默认接收卡、包装</span></div>
        <x-admin.repeater name="spec[extra]" :rows="$specExtraRows" :blank="['label' => '', 'value' => '']" add-label="添加参数" :max="30" title="row.label || '新参数'" empty="没有附加参数。">
            <div class="grid gap-3 sm:grid-cols-[1fr_2fr]">
                <input type="text" class="adm-input" :name="field(index, 'label')" x-model="row.label" maxlength="100" placeholder="Cabinet material" aria-label="参数名称">
                <input type="text" class="adm-input" :name="field(index, 'value')" x-model="row.value" maxlength="255" placeholder="Die-casting aluminium" aria-label="参数值">
            </div>
        </x-admin.repeater>
    </div>
    <div class="mt-5">
        <x-admin.textarea name="spec[note]" label="参数备注" :value="$spec->note" rows="2" maxlength="2000" hint="显示在参数表下方和 PDF 报价单里，例如「主控（发送卡/视频处理器）不含在价格里」。" />
    </div>
</x-admin.card>
