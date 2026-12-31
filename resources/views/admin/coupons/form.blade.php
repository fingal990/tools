@use('App\Enums\CouponType')
@use('Illuminate\Support\Js')
@php
    $editing = $coupon->exists;
    $readonly = $editing && ! auth('admin')->user()->can('update', $coupon);
    $type = old('type', $coupon->type?->value ?? CouponType::Percent->value);
    $automatic = (bool) old('is_automatic', $coupon->is_automatic);
    $datetime = fn ($value) => $value?->format('Y-m-d\TH:i');
    $usedUp = $coupon->usage_limit !== null && $coupon->times_used >= $coupon->usage_limit;
    // 和优惠活动列表的状态列一致；另外标出次数已用完的（结算时 Coupon::rejectionReason 不让再用）
    [$statusLabel, $statusColor] = match (true) {
        ! $editing => [null, null],
        $coupon->isRunning() && $usedUp => ['已用完', 'rose'],
        $coupon->isRunning() => ['进行中', 'emerald'],
        ! $coupon->is_active => ['已停用', 'slate'],
        (bool) $coupon->starts_at?->isFuture() => ['未开始', 'amber'],
        default => ['已结束', 'slate'],
    };
@endphp
<x-layouts.admin :title="$editing ? '编辑优惠活动' : '新建优惠活动'">
    <x-admin.edit-page :title="$editing ? '编辑优惠活动：'.$coupon->name : '新建优惠活动'"
                       description="设置顾客在结算页输入的优惠码，或者订单达到条件时自动减免的满减活动。"
                       :back="route('admin.coupons.index')"
                       :action="$editing ? route('admin.coupons.update', $coupon) : route('admin.coupons.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing" :readonly="$readonly"
                       :submit="$editing ? '保存修改' : '创建活动'"
                       :status="$statusLabel" :status-color="$statusColor"
                       :x-data="'{ automatic: '.Js::from($automatic).', type: '.Js::from($type).' }'">
        <x-admin.form-section icon="ticket" title="活动名称和使用方式" en="Name & Usage" required
                              description="每笔订单最多用一个优惠：顾客输入了优惠码就只用优惠码；没有输入时，系统从符合条件的自动满减里选优惠最多的一个。">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="name" label="活动名称" en="Name" :value="$coupon->name" required maxlength="255" placeholder="例如：满 $80 减 $10" hint="自动满减生效时，顾客在购物车里看到这个名称。" wrapper-class="sm:col-span-2" />
                <div @change="if ($event.target.type === 'checkbox') automatic = $event.target.checked">
                    <x-admin.switch name="is_automatic" label="自动生效（无需输入优惠码）" en="Automatic" hint="订单达到条件时自动减免。" :checked="(bool) $coupon->is_automatic" />
                </div>
                <div x-show="!automatic" x-cloak>
                    <x-admin.input name="code" label="优惠码" en="Code" :value="$coupon->code" maxlength="50" placeholder="SUMMER10" class="font-mono uppercase"
                                   hint="顾客在结算页输入这个代码（不区分大小写，保存为大写）。只能用英文字母、数字、- 和 _。" />
                </div>
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="receipt" tone="indigo" title="优惠规则" en="Discount Rules" required>
            <x-admin.field name="type" label="优惠类型" en="Discount Type" required>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach ([
                        [CouponType::Percent, '按比例打折，例如 15% off', 'receipt'],
                        [CouponType::Fixed, '直接减去固定金额', 'money'],
                        [CouponType::FreeShipping, '免掉这笔订单的运费', 'truck'],
                    ] as [$case, $description, $icon])
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition"
                               :class="type === @js($case->value) ? 'border-sky-400 bg-sky-50 ring-2 ring-sky-100' : 'border-slate-200 bg-white hover:border-slate-300'">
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
                    <x-admin.input name="percent_value" label="折扣比例" en="Percent Off" type="number" min="1" max="100" step="1" suffix="%" hint="按商品金额打折，运费不打折。"
                                   :value="$coupon->type === CouponType::Percent ? $coupon->value : null" required x-bind:required="type === 'percent'" />
                </div>
                <div x-show="type === @js(CouponType::Fixed->value)" x-cloak>
                    <x-admin.money name="fixed_value" label="立减金额" en="Amount Off" :value="$coupon->type === CouponType::Fixed ? $coupon->value : null" required x-bind:required="type === 'fixed'"
                                   hint="从商品金额里减，最多减到 0，不抵运费。" />
                </div>
                <x-admin.money name="min_subtotal" label="最低消费门槛" en="Minimum Subtotal" :value="$coupon->min_subtotal" hint="按商品金额（不含运费）计算，例如满 $80 减 $10 填 80；留空表示没有门槛。" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="users" tone="emerald" title="使用限制" en="Usage Limits">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="usage_limit" label="总使用次数上限" en="Usage Limit" type="number" min="1" :value="$coupon->usage_limit" hint="留空表示不限次数。" />
                <div class="sm:pt-6">
                    <x-admin.switch name="once_per_customer" label="每位顾客限用一次" en="Once per Customer" hint="按下单邮箱判断，已取消的订单不算。" :checked="(bool) $coupon->once_per_customer" />
                </div>
            </div>
        </x-admin.form-section>

        <x-slot:publish>
            <x-admin.switch name="is_active" label="启用活动" en="Active" hint="关闭后顾客不能再使用；已经下的订单不受影响。" :checked="(bool) $coupon->is_active" />
            <x-admin.input name="starts_at" label="开始时间" en="Starts At" type="datetime-local" :value="$datetime($coupon->starts_at)" hint="留空表示立即生效。" />
            <x-admin.input name="ends_at" label="结束时间" en="Ends At" type="datetime-local" :value="$datetime($coupon->ends_at)" hint="留空表示永久有效。" />
        </x-slot:publish>

        @if ($editing)
            <x-slot:aside>
                <x-admin.side-card title="使用情况" :badge="$coupon->times_used.' 次'">
                    <p>已使用 <strong class="font-mono text-slate-900">{{ $coupon->times_used }}</strong> 次{{ $coupon->usage_limit ? '，还可使用 '.max(0, $coupon->usage_limit - $coupon->times_used).' 次' : '，不限次数' }}。</p>
                    <p>取消订单会退回使用次数。</p>
                </x-admin.side-card>
            </x-slot:aside>
        @endif
    </x-admin.edit-page>
</x-layouts.admin>
