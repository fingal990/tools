@php
    $editing = $rate->exists;
    $readonly = $rate->exists && ! auth('admin')->user()->can('update', $rate);
@endphp
<x-layouts.admin :title="$editing ? '编辑税率' : '新增税率'">
    <form method="POST" action="{{ $editing ? route('admin.tax-rates.update', $rate) : route('admin.tax-rates.store') }}" class="mx-auto w-full max-w-3xl space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <x-admin.page-header :title="$editing ? '编辑税率：'.$rate->name : '新增税率'" :back="route('admin.tax-rates.index')" />

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">

        <x-admin.card>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="税种名称" :value="$rate->name" required maxlength="255" placeholder="VAT" hint="结算页向顾客展示的名称。" />
                <x-admin.input name="rate" label="税率" type="number" :value="$rate->rate !== null ? (float) $rate->rate : null" required min="0" max="100" step="0.001" suffix="%" />
                <x-admin.combobox name="country_code" label="国家/地区" :options="config('countries')" :value="$rate->country_code" required placeholder="选择国家/地区" />
                <x-admin.input name="state" label="州 / 省" :value="$rate->state" maxlength="100" placeholder="留空表示全国统一" hint="填写时需与顾客地址里的写法一致（例如 CA）。" />
                <x-admin.switch name="applies_to_shipping" label="运费同步计税" hint="打开后，运费也按这个税率计税。" :checked="(bool) $rate->applies_to_shipping" class="sm:col-span-2" />
            </div>
        </x-admin.card>

        <div class="flex justify-end gap-2">
            <a href="{{ route('admin.tax-rates.index') }}" class="adm-btn adm-btn-secondary">取消</a>
            @unless ($readonly)
                <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加税率' }}</button>
            @endunless
        </div>
        </fieldset>
    </form>
</x-layouts.admin>
