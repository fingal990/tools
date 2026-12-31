@php
    $editing = $rate->exists;
    $readonly = $rate->exists && ! auth('admin')->user()->can('update', $rate);
    $canDelete = $editing && auth('admin')->user()->can('delete', $rate);
@endphp
<x-layouts.admin :title="$editing ? '编辑税率' : '新增税率'">
    <x-admin.edit-page :title="$editing ? '编辑税率：'.$rate->name : '新增税率'"
                       description="顾客结账时，收货地址在这个国家/地区的订单会按这个税率加税，按扣除优惠后的金额计算。"
                       :back="route('admin.tax-rates.index')"
                       :action="$editing ? route('admin.tax-rates.update', $rate) : route('admin.tax-rates.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '添加税率'"
                       :delete-form="$canDelete ? 'delete-tax-rate' : null" delete-label="删除税率">
        <x-admin.form-section icon="calculator" title="税种和税率" en="Tax & Rate" required
                              description="商品价格不含税。顾客在结账页看到「税种名称（税率）」和税额，例如 VAT (20%)，税额加到订单总额里。">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="税种名称" en="Tax Name" :value="$rate->name" required maxlength="255" placeholder="VAT" hint="结账页和订单里显示的名称，例如 VAT、GST、Sales tax。" />
                <x-admin.input name="rate" label="税率" en="Tax Rate" type="number" :value="$rate->rate !== null ? (float) $rate->rate : null" required min="0" max="100" step="0.001" suffix="%" hint="最多三位小数，例如 8.875。" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="map-pin" tone="indigo" title="适用地区" en="Region"
                              description="按顾客的收货地址匹配。同一个国家既有州/省税率又有全国税率时，州/省的优先。">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.combobox name="country_code" label="国家/地区" en="Country/Region" :options="config('countries')" :value="$rate->country_code" required placeholder="选择国家/地区" />
                <x-admin.input name="state" label="州 / 省" en="State / Province" :value="$rate->state" maxlength="100" placeholder="留空表示全国统一" hint="和顾客地址里的写法一致才生效（例如 CA），不分大小写。" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="truck" tone="amber" title="运费是否计税" en="Shipping Tax">
            <x-admin.switch name="applies_to_shipping" label="运费同步计税" en="Tax Shipping" hint="打开后，运费也按这个税率加税；关闭时只对商品金额加税。" :checked="(bool) $rate->applies_to_shipping" />
        </x-admin.form-section>
    </x-admin.edit-page>

    @if ($canDelete)
        <x-admin.delete-form id="delete-tax-rate" :action="route('admin.tax-rates.destroy', $rate)" title="删除税率"
                             :message="'删除「'.$rate->name.'」后，该地区结账时不再加这项税。'" />
    @endif
</x-layouts.admin>
