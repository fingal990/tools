@php
    $editing = $rate->exists;
    $readonly = $rate->exists && ! auth('admin')->user()->can('update', $rate);
    $canDelete = $editing && auth('admin')->user()->can('delete', $rate);
@endphp
<x-layouts.admin :title="$editing ? '编辑税率' : '新增税率'">
    <form method="POST" action="{{ $editing ? route('admin.tax-rates.update', $rate) : route('admin.tax-rates.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑税率：'.$rate->name : '新增税率'" :back="route('admin.tax-rates.index')"
                             description="顾客结账时，收货地址在这个国家/地区的订单会按这个税率加税，按扣除优惠后的金额计算。" />

        <fieldset @disabled($readonly) class="min-w-0">
            <x-admin.settings-panel title="税率信息" description="商品价格不含税，税额在结账页单独列出，加到订单总额里。">
                <x-admin.settings-group number="1" title="税种和税率" description="顾客在结账页看到「税种名称（税率）」和税额，例如 VAT (20%)。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="name" label="税种名称" :value="$rate->name" required maxlength="255" placeholder="VAT" hint="结账页和订单里显示的名称，例如 VAT、GST、Sales tax。" />
                        <x-admin.input name="rate" label="税率" type="number" :value="$rate->rate !== null ? (float) $rate->rate : null" required min="0" max="100" step="0.001" suffix="%" hint="最多三位小数，例如 8.875。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="适用地区" description="按顾客的收货地址匹配。同一个国家既有州/省税率又有全国税率时，州/省的优先。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.combobox name="country_code" label="国家/地区" :options="config('countries')" :value="$rate->country_code" required placeholder="选择国家/地区" />
                        <x-admin.input name="state" label="州 / 省" :value="$rate->state" maxlength="100" placeholder="留空表示全国统一" hint="和顾客地址里的写法一致才生效（例如 CA），不分大小写。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="运费是否计税">
                    <x-admin.switch name="applies_to_shipping" label="运费同步计税" hint="打开后，运费也按这个税率加税；关闭时只对商品金额加税。" :checked="(bool) $rate->applies_to_shipping" />
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </fieldset>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加税率'" :cancel="route('admin.tax-rates.index')" :readonly="$readonly"
                              :delete-form="$canDelete ? 'delete-tax-rate' : null" />
    </form>

    @if ($canDelete)
        <x-admin.delete-form id="delete-tax-rate" :action="route('admin.tax-rates.destroy', $rate)" title="删除税率"
                             :message="'删除「'.$rate->name.'」后，该地区结账时不再加这项税。'" />
    @endif
</x-layouts.admin>
