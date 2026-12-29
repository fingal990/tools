<x-layouts.admin title="店铺设置">
    <form method="POST" action="{{ route('admin.settings.update') }}" class="mx-auto w-full max-w-4xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin.page-header title="店铺设置" description="店铺名称、联系方式、统计代码和订单相关设置。">
            <x-slot:actions>
                @unless ($readonly)
                    <button type="submit" class="adm-btn adm-btn-primary">保存全部设置</button>
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        <fieldset @disabled($readonly) class="min-w-0 space-y-6">

        <x-admin.card title="店铺基础资料">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="store_name" label="店铺名称" :value="$settings['store_name']" maxlength="100" :placeholder="config('app.name')" hint="显示在前台顶部、页面标题和系统邮件里。" />
                <x-admin.input name="contact_email" label="联系邮箱" type="email" :value="$settings['contact_email']" maxlength="255" hint="显示在前台页脚。" />
                <x-admin.input name="phone" label="联系电话" type="tel" :value="$settings['phone']" maxlength="32" />
                <x-admin.textarea name="address" label="公司 / 发货地址" :value="$settings['address']" rows="3" maxlength="500" />
            </div>
        </x-admin.card>

        <x-admin.card title="统计与分析">
            <x-admin.input name="ga4_measurement_id" label="Google Analytics 4 衡量 ID" :value="$settings['ga4_measurement_id']" placeholder="G-XXXXXXXXXX" class="font-mono"
                           hint="访客同意 Cookie 后才会加载 GA4。启用前请在隐私政策里说明。" />
        </x-admin.card>

        <x-admin.card title="订单与库存">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.input name="order_notification_email" label="新订单通知邮箱" type="email" :value="$settings['order_notification_email']" maxlength="255" hint="每笔已付款订单都发提醒到这个邮箱；留空则不发送。" />
                <x-admin.input name="low_stock_threshold" label="低库存预警阈值" type="number" min="0" :value="$settings['low_stock_threshold']" required hint="库存小于或等于这个数时，商品显示为低库存。" />
                <x-admin.field name="display_currencies" label="参考展示币种" class="sm:col-span-2"
                               :hint="'顾客可以切换这些币种查看参考价格；实际结算仍按 '.config('shop.currency').' 计价，汇率每天自动更新。'">
                    @php($chosen = old('display_currencies', $settings['display_currencies']))
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach (App\Support\Currencies::SUPPORTED as $code => $name)
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-[13px] hover:bg-slate-50">
                                <input type="checkbox" name="display_currencies[]" value="{{ $code }}" @checked(in_array($code, (array) $chosen, true))>
                                <span class="font-mono font-bold text-slate-700">{{ $code }}</span>
                                <span class="truncate text-[11px] text-slate-400">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field>
            </div>
        </x-admin.card>

        @unless ($readonly)
            <div class="flex justify-end">
                <button type="submit" class="adm-btn adm-btn-primary">保存全部设置</button>
            </div>
        @endunless
        </fieldset>
    </form>
</x-layouts.admin>
