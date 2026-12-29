@use('App\Enums\CouponType')
@php
    $editing = $coupon->exists;
    $readonly = $coupon->exists && ! auth('admin')->user()->can('update', $coupon);
    $type = old('type', $coupon->type?->value ?? CouponType::Percent->value);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
@endphp
<x-layouts.admin :title="$editing ? '编辑优惠活动' : '新建优惠活动'">
    <form method="POST" action="{{ $editing ? route('admin.coupons.update', $coupon) : route('admin.coupons.store') }}" class="mx-auto w-full max-w-4xl space-y-6"
          x-data="{ automatic: @js((bool) old('is_automatic', $coupon->is_automatic)), type: @js($type) }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif


        <x-admin.page-header :title="$editing ? '编辑优惠活动：'.$coupon->name : '新建优惠活动'" :back="route('admin.coupons.index')">
            <x-slot:actions>
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '创建活动' }}</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">

        <x-admin.card title="活动信息">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="活动名称" :value="$coupon->name" required maxlength="255" placeholder="例如：满 $80 减 $10" hint="自动满减生效时，顾客在购物车里看到这个名称。" wrapper-class="sm:col-span-2" />
                <div @change="if ($event.target.type === 'checkbox') automatic = $event.target.checked">
                    <x-admin.switch name="is_automatic" label="自动生效（无需输入优惠码）" hint="订单达到条件时自动减免。" :checked="(bool) $coupon->is_automatic" />
                </div>
                <x-admin.switch name="is_active" label="启用活动" :checked="(bool) $coupon->is_active" />
                <div x-show="!automatic" x-cloak class="sm:col-span-2">
                    <x-admin.input name="code" label="优惠码" :value="$coupon->code" maxlength="50" placeholder="SUMMER10" hint="顾客在结算页输入这个代码（不区分大小写，保存为大写）。" class="font-mono uppercase" />
                </div>
            </div>
        </x-admin.card>

        <x-admin.card title="优惠规则">
            <div class="space-y-5">
                <x-admin.field name="type" label="优惠类型" required>
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ([
                            [CouponType::Percent, '按比例打折，例如 15% off', 'receipt'],
                            [CouponType::Fixed, '直接减去固定金额', 'money'],
                            [CouponType::FreeShipping, '免掉这笔订单的运费', 'truck'],
                        ] as [$case, $description, $icon])
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition"
                                   :class="type === @js($case->value) ? 'border-sky-400 bg-sky-50/60 ring-2 ring-sky-100' : 'border-slate-200 hover:border-slate-300'">
                                <input type="radio" name="type" value="{{ $case->value }}" x-model="type" class="mt-0.5" @checked($type === $case->value)>
                                <span>
                                    <span class="flex items-center gap-1.5 text-[13px] font-bold text-slate-800"><x-admin.icon :name="$icon" class="h-4 w-4 text-slate-400" /> {{ $case->getLabel() }}</span>
                                    <span class="mt-0.5 block text-[11px] text-slate-500">{{ $description }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div x-show="type === @js(CouponType::Percent->value)" x-cloak>
                        <x-admin.input name="percent_value" label="折扣比例" type="number" min="1" max="100" step="1" suffix="%"
                                       :value="$coupon->type === CouponType::Percent ? $coupon->value : null" required x-bind:required="type === 'percent'" />
                    </div>
                    <div x-show="type === @js(CouponType::Fixed->value)" x-cloak>
                        <x-admin.money name="fixed_value" label="立减金额" :value="$coupon->type === CouponType::Fixed ? $coupon->value : null" required x-bind:required="type === 'fixed'" />
                    </div>
                    <x-admin.money name="min_subtotal" label="最低消费门槛" :value="$coupon->min_subtotal" hint="例如满 $80 减 $10 填 80；留空表示没有门槛。" />
                </div>
            </div>
        </x-admin.card>

        <x-admin.card title="使用限制与有效期">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="starts_at" label="开始时间" type="datetime-local" :value="$datetime($coupon->starts_at)" hint="留空表示立即生效。" />
                <x-admin.input name="ends_at" label="结束时间" type="datetime-local" :value="$datetime($coupon->ends_at)" hint="留空表示永久有效。" />
                <x-admin.input name="usage_limit" label="总使用次数上限" type="number" min="1" :value="$coupon->usage_limit" hint="留空表示不限次数。" />
                <div class="pt-6">
                    <x-admin.switch name="once_per_customer" label="每位顾客限用一次" hint="按下单邮箱判断。" :checked="(bool) $coupon->once_per_customer" />
                </div>
                @if ($editing)
                    <div class="rounded-xl bg-slate-50 px-4 py-3 text-xs text-slate-500 sm:col-span-2">
                        已使用 <strong class="font-mono text-slate-900">{{ $coupon->times_used }}</strong> 次{{ $coupon->usage_limit ? '，还可使用 '.max(0, $coupon->usage_limit - $coupon->times_used).' 次' : '' }}。取消订单会退回使用次数。
                    </div>
                @endif
            </div>
        </x-admin.card>

        <div class="flex justify-end gap-2">
            <a href="{{ route('admin.coupons.index') }}" class="adm-btn adm-btn-secondary">取消</a>
            @unless ($readonly)
                <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '创建活动' }}</button>
            @endunless
        </div>
        </fieldset>
    </form>
</x-layouts.admin>
