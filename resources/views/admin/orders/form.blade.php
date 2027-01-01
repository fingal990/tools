{{--
    后台开单：新建订单、从报价单生成订单（$quote）、修改还没收钱的后台订单（$order->exists）。
    表单的初始内容（$state，见 App\Services\Orders\OrderDraft）放在 #order-form-state 里，由 order-form.js 读出来；
    商品行、合计、订金都由它计算显示，保存时服务器重新计算所有金额。
--}}
@php
    $editing = $order->exists;
    $fromQuote = $quote !== null && ! $editing;
    $title = match (true) {
        $editing => '编辑订单 #'.$order->number,
        $fromQuote => '从报价单生成订单',
        default => '新建订单',
    };
    $description = match (true) {
        $editing => '还没收到付款，可以修改客户、明细和金额；保存时按新的明细重新计算金额和库存。收到第一笔钱以后只能查看。',
        $fromQuote => "报价单 {$quote->number} 里收费的行和已含在箱体价格里的行已经带进来，单价和数量都可以改。保存后报价单改为「已成交」。",
        default => '按和客户谈好的价格开订单。保存后订单只能银行转账：设了订金是「待付订金」，没设是「待付款」；顾客在网站「我的订单」里能看到。',
    };
    $back = match (true) {
        $editing => route('admin.orders.show', $order),
        $fromQuote => route('admin.quotes.show', $quote),
        default => route('admin.orders.index'),
    };
    $rowErrors = collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, 'items.'))->map(fn ($messages) => $messages[0]);
    $formState = [
        ...$state,
        'errors' => (object) $rowErrors->all(),
        'urls' => ['products' => route('admin.orders.lookup.products'), 'customers' => route('admin.orders.lookup.customers')],
        'currency' => config('shop.currency'),
    ];
    $money = 'adm-input pl-7';
@endphp
<x-layouts.admin :title="$title">
    <x-admin.edit-page :title="$title" :description="$description" :back="$back"
                       :action="$editing ? route('admin.orders.update', $order) : route('admin.orders.store')"
                       :method="$editing ? 'PUT' : 'POST'" :editing="$editing"
                       :submit="$editing ? '保存修改' : '创建订单'"
                       :status="$editing ? $order->statusLabel() : '待付订金'" status-color="amber" publish-title="状态和金额"
                       x-data="adminOrderForm('order-form-state')">
        <script type="application/json" id="order-form-state">@json($formState)</script>
        @if ($fromQuote)
            <input type="hidden" name="quote_id" value="{{ $quote->id }}">
        @endif
        @error('quote_id')
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[13px] font-semibold text-rose-700">{{ $message }}</div>
        @enderror

        <x-admin.form-section icon="user" title="客户" en="Customer" required
                              description="搜已有客户，或者直接填邮箱和姓名。有客户用这个邮箱时，订单关联到他的账号（不改他的资料）；没有时自动新建一个客户账号，不发邮件。">
            <div class="relative" @click.outside="customerOpen = false">
                <label for="order-customer-search" class="adm-label">搜索已有客户 <span class="font-medium text-slate-400">(Find Customer)</span></label>
                <div class="relative">
                    <x-admin.icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input type="search" id="order-customer-search" class="adm-input pl-9" autocomplete="off" placeholder="输入姓名、邮箱、公司或电话…"
                           x-model="customerQuery" @focus="customerOpen = true" @keydown.escape="customerOpen = false" @keydown.enter.prevent="customerResults[0] && pickCustomer(customerResults[0])">
                </div>
                <div x-show="customerOpen && customerQuery.trim().length >= 2" x-cloak class="absolute z-40 mt-1.5 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                    <ul class="max-h-64 overflow-y-auto p-1">
                        <template x-for="result in customerResults" :key="result.id">
                            <li>
                                <button type="button" class="flex w-full flex-col items-start rounded-lg px-3 py-2 text-left hover:bg-sky-50" @click="pickCustomer(result)">
                                    <span class="text-[13px] font-bold text-slate-800" x-text="result.name"></span>
                                    <span class="text-[11px] text-slate-500" x-text="[result.email, result.company].filter(Boolean).join(' · ')"></span>
                                </button>
                            </li>
                        </template>
                        <li x-show="!customerLoading && customerResults.length === 0" class="px-3 py-4 text-center text-xs text-slate-400">没有找到客户，直接在下面填写就行。</li>
                        <li x-show="customerLoading" class="px-3 py-4 text-center text-xs text-slate-400">正在搜索…</li>
                    </ul>
                </div>
                <p x-show="pickedCustomer" x-cloak class="mt-2 text-[12px] text-emerald-700">
                    已选客户 <strong x-text="pickedCustomer && pickedCustomer.name"></strong>，订单会关联到这个账号。
                </p>
            </div>
            <div class="mt-5 grid gap-5 md:grid-cols-2">
                <x-admin.input name="customer[email]" label="客户邮箱" en="Email" type="email" required maxlength="255" x-model="customer.email" autocomplete="off"
                               hint="顾客用这个邮箱登录网站查看订单，订单邮件也发到这里。" />
                <x-admin.input name="customer[name]" label="客户姓名" en="Name" required maxlength="255" x-model="customer.name" />
                <x-admin.input name="customer[company]" label="公司" en="Company" maxlength="255" x-model="customer.company" />
                <x-admin.input name="customer[phone]" label="电话 / WhatsApp" en="Phone" maxlength="32" x-model="customer.phone" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="map-pin" tone="indigo" title="收货地址" en="Shipping Address"
                              description="和网站结账的收货地址一样。FOB、EXW 这类由客户自己安排运输的订单，可以先只填收货人和国家/地区。">
            <div class="grid gap-5 md:grid-cols-2">
                <x-admin.input name="address[first_name]" label="收货人名字" en="First Name" required maxlength="100" x-model="address.first_name" />
                <x-admin.input name="address[last_name]" label="收货人姓氏" en="Last Name" maxlength="100" x-model="address.last_name" />
                <x-admin.input name="address[company]" label="公司" en="Company" maxlength="255" x-model="address.company" />
                <x-admin.input name="address[phone]" label="收货电话" en="Phone" maxlength="32" x-model="address.phone" />
                <x-admin.input name="address[line1]" label="地址" en="Address" maxlength="255" x-model="address.line1" wrapper-class="md:col-span-2" />
                <x-admin.input name="address[line2]" label="地址第二行" en="Address Line 2" maxlength="255" x-model="address.line2" wrapper-class="md:col-span-2" placeholder="门牌、楼层、单元（可不填）" />
                <x-admin.input name="address[city]" label="城市" en="City" maxlength="100" x-model="address.city" />
                <x-admin.input name="address[state]" label="州/省" en="State / Province" maxlength="100" x-model="address.state" />
                <x-admin.input name="address[postal_code]" label="邮编" en="Postal Code" maxlength="20" x-model="address.postal_code" />
                <x-admin.select name="address[country_code]" label="国家/地区" en="Country/Region" :options="$countries" placeholder="请选择" required x-model="address.country_code" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="bag" tone="emerald" title="商品明细" en="Line Items"
                              description="搜索商品加一行，名称、SKU 和单价自动带出；服务、安装或报价单里含在箱体价格里的配件用「添加自定义行」。单价和数量都可以改。">
            <div class="flex flex-wrap items-end gap-3">
                <div class="relative min-w-[240px] flex-1" @click.outside="productOpen = false">
                    <label for="order-product-search" class="adm-label">搜索商品 <span class="font-medium text-slate-400">(Find Product)</span></label>
                    <div class="relative">
                        <x-admin.icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input type="search" id="order-product-search" class="adm-input pl-9" autocomplete="off" placeholder="输入名称、中文名或 SKU…"
                               x-model="productQuery" @focus="productOpen = true" @keydown.escape="productOpen = false" @keydown.enter.prevent="productResults[0] && addProduct(productResults[0])">
                    </div>
                    <div x-show="productOpen && productQuery.trim().length >= 2" x-cloak class="absolute z-40 mt-1.5 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                        <ul class="max-h-72 overflow-y-auto p-1">
                            <template x-for="result in productResults" :key="result.product_id + '-' + (result.product_variant_id || 0)">
                                <li>
                                    <button type="button" class="flex w-full items-start justify-between gap-3 rounded-lg px-3 py-2 text-left hover:bg-sky-50" @click="addProduct(result)">
                                        <span class="min-w-0">
                                            <span class="block truncate text-[13px] font-bold text-slate-800" x-text="result.label"></span>
                                            <span class="block text-[11px] text-slate-500">
                                                <span class="font-mono" x-text="result.sku || '无 SKU'"></span>
                                                · <span x-text="stockText(result)"></span>
                                                <span x-show="!result.is_active" class="text-amber-700">· 已下架</span>
                                            </span>
                                        </span>
                                        <span class="shrink-0 font-mono text-[13px] font-bold text-slate-700" x-text="result.price_label"></span>
                                    </button>
                                </li>
                            </template>
                            <li x-show="!productLoading && productResults.length === 0" class="px-3 py-4 text-center text-xs text-slate-400">没有找到商品，可以用「添加自定义行」手动填写。</li>
                            <li x-show="productLoading" class="px-3 py-4 text-center text-xs text-slate-400">正在搜索…</li>
                        </ul>
                    </div>
                </div>
                <button type="button" class="adm-btn adm-btn-secondary" @click="addCustom()"><x-admin.icon name="plus" class="h-4 w-4" /> 添加自定义行</button>
            </div>

            @error('items')
                <p class="adm-error mt-3">{{ $message }}</p>
            @enderror

            <div class="mt-4 space-y-3">
                <template x-for="(row, index) in items" :key="row._key">
                    <div class="relative rounded-2xl border border-slate-200 bg-white p-4 pr-12" data-order-line>
                        <input type="hidden" :name="field(index, 'product_id')" :value="row.product_id ?? ''">
                        <input type="hidden" :name="field(index, 'product_variant_id')" :value="row.product_variant_id ?? ''">
                        <button type="button" class="adm-icon-btn is-danger absolute top-3 right-3 h-8 w-8" @click="removeLine(index)" title="删除这一行" aria-label="删除这一行"><x-admin.icon name="trash" class="h-4 w-4" /></button>
                        <div class="grid grid-cols-2 gap-3 md:grid-cols-12">
                            {{-- 第一排：名称、SKU、单价；第二排：数量、备注、小计。单价和 SKU 要放得下 9999999.99 和常见的型号 --}}
                            <div class="col-span-2 md:col-span-5">
                                <label class="adm-label" :for="'line-name-' + row._key"><span class="mr-1 font-mono text-slate-400" x-text="(index + 1) + '.'"></span>商品名称 <span class="font-medium text-slate-400">(Item)</span> <span class="text-rose-500">*</span></label>
                                <input type="text" class="adm-input" :id="'line-name-' + row._key" :name="field(index, 'name')" x-model="row.name" maxlength="255" required>
                                <p class="adm-error" x-show="error(index, 'name')" x-text="error(index, 'name')"></p>
                            </div>
                            <div class="col-span-2 md:col-span-4">
                                <label class="adm-label" :for="'line-sku-' + row._key">SKU</label>
                                <input type="text" class="adm-input font-mono" :id="'line-sku-' + row._key" :name="field(index, 'sku')" x-model="row.sku" maxlength="255">
                            </div>
                            <div class="md:col-span-3">
                                <label class="adm-label" :for="'line-price-' + row._key">单价 <span class="font-medium text-slate-400">(Unit Price)</span></label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-[13px] font-semibold text-slate-400">$</span>
                                    <input type="number" min="0" step="0.01" inputmode="decimal" class="{{ $money }}" :id="'line-price-' + row._key" :name="field(index, 'unit_price')" x-model="row.unit_price" required>
                                </div>
                                <p class="adm-error" x-show="error(index, 'unit_price')" x-text="error(index, 'unit_price')"></p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="adm-label" :for="'line-qty-' + row._key">数量 <span class="font-medium text-slate-400">(Qty)</span></label>
                                <input type="number" min="1" step="1" inputmode="numeric" class="adm-input" :id="'line-qty-' + row._key" :name="field(index, 'quantity')" x-model="row.quantity" required
                                       :class="overStock(row) && 'is-invalid'">
                            </div>
                            <div class="col-span-2 md:col-span-7">
                                <label class="adm-label" :for="'line-note-' + row._key">备注（顾客能看到）<span class="font-medium text-slate-400">(Note)</span></label>
                                <input type="text" class="adm-input" :id="'line-note-' + row._key" :name="field(index, 'note')" x-model="row.note" maxlength="255" placeholder="英文，例如 Included in display price">
                                <p class="adm-error" x-show="error(index, 'note')" x-text="error(index, 'note')"></p>
                            </div>
                            <div class="col-span-2 flex items-baseline justify-end gap-3 md:col-span-3 md:block md:text-right">
                                <span class="adm-label">小计 <span class="font-medium text-slate-400">(Amount)</span></span>
                                <div class="font-mono text-[14px] font-bold text-slate-900 md:pt-2" x-text="format(lineTotal(row))"></div>
                            </div>
                        </div>
                        <p class="mt-2 text-[12px]" :class="overStock(row) ? 'font-bold text-rose-600' : 'text-slate-500'" data-stock>
                            <span x-show="row.variant_name" x-text="'规格：' + row.variant_name + ' · '"></span>
                            <span x-text="stockText(row)"></span>
                        </p>
                        <p class="adm-error" x-show="error(index, 'quantity')" x-text="error(index, 'quantity')"></p>
                        <p class="adm-error" x-show="error(index, 'product_variant_id')" x-text="error(index, 'product_variant_id')"></p>
                    </div>
                </template>
                <p x-show="items.length === 0" class="rounded-2xl border border-dashed border-slate-200 px-4 py-8 text-center text-xs text-slate-400">还没有商品。搜索商品加一行，或者点「添加自定义行」。</p>
            </div>

            <template x-if="optional.length > 0">
                <div class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    <h3 class="text-[13px] font-bold text-slate-800">报价单里的可选项目</h3>
                    <p class="mt-0.5 text-[12px] text-slate-500">默认不带进订单。客户要哪一项，点「加入订单」后再填单价和数量。</p>
                    <ul class="mt-3 divide-y divide-slate-200 text-[13px]">
                        <template x-for="option in optional" :key="option._key">
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0 text-slate-700" x-text="option.name"></span>
                                <button type="button" class="adm-btn adm-btn-secondary adm-btn-sm shrink-0" @click="addOptional(option)" :disabled="option.added" x-text="option.added ? '已加入' : '加入订单'"></button>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </x-admin.form-section>

        <x-admin.form-section icon="truck" tone="amber" title="运费和费用" en="Shipping & Charges"
                              description="按和客户谈好的填写，没有的填 0。顾客在订单页、订单邮件和形式发票上看到这些金额。">
            <div class="grid gap-5 md:grid-cols-2">
                <x-admin.input name="shipping_method_name" label="运输方式" en="Shipping Method" required maxlength="255" x-model="shipping_method_name" wrapper-class="md:col-span-2"
                               placeholder="Sea freight FOB" hint="英文，例如 Sea freight FOB、Air freight DDP、EXW（客户自提）。" />
                <x-admin.input name="shipping_total" label="运费" en="Shipping" type="number" min="0" step="0.01" inputmode="decimal" prefix="$" x-model="shipping_total" />
                <x-admin.input name="discount_total" label="折扣" en="Discount" type="number" min="0" step="0.01" inputmode="decimal" prefix="$" x-model="discount_total" hint="从商品小计里减掉的金额。" />
                <x-admin.input name="tax_total" label="税费" en="Tax" type="number" min="0" step="0.01" inputmode="decimal" prefix="$" x-model="tax_total" />
            </div>
        </x-admin.form-section>

        <x-admin.form-section icon="money" tone="violet" title="付款条款" en="Payment Terms"
                              description="订金默认是总额的 30%，可以改比例，也可以直接改金额。收到订金后订单变成「生产中」，尾款付清后才能发货。订金填 0 表示一次付清全款。">
            <div class="grid gap-5 md:grid-cols-2">
                <x-admin.input name="deposit_percent" label="订金比例" en="Deposit %" type="number" min="0" max="100" step="0.01" inputmode="decimal" suffix="%"
                               x-model="deposit_percent" x-on:input="setPercent($event.target.value)" />
                <x-admin.input name="deposit_amount" label="订金金额" en="Deposit Amount" type="number" min="0" step="0.01" inputmode="decimal" prefix="$"
                               x-model="deposit_amount" x-on:input="setAmount($event.target.value)" hint="改了商品或运费后，按上次改的比例或金额重新算。" />
                <x-admin.textarea name="payment_terms" label="付款条款" en="Payment Terms" rows="3" maxlength="2000" x-model="payment_terms" wrapper-class="md:col-span-2"
                                  hint="英文，顾客在订单页和订单邮件里看到。默认用店铺设置「报价单」里的付款条款。" />
            </div>
        </x-admin.form-section>

        <x-slot:publish>
            <dl class="space-y-1.5 text-[13px]" data-order-totals>
                <div class="flex justify-between"><dt class="text-slate-500">商品小计</dt><dd class="font-mono" x-text="format(subtotal)"></dd></div>
                <div class="flex justify-between" x-show="discount > 0"><dt class="text-slate-500">折扣</dt><dd class="font-mono text-emerald-700" x-text="'−' + format(discount)"></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">运费</dt><dd class="font-mono" x-text="format(shipping)"></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">税费</dt><dd class="font-mono" x-text="format(tax)"></dd></div>
                <div class="flex justify-between border-t border-slate-100 pt-2 text-[15px] font-extrabold text-slate-900"><dt>总额</dt><dd class="font-mono" x-text="format(total)"></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">订金<span x-show="hasDeposit" x-text="'（' + percentLabel + '）'"></span></dt><dd class="font-mono font-semibold text-amber-700" x-text="hasDeposit ? format(deposit) : '不收订金'"></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">尾款</dt><dd class="font-mono font-semibold" x-text="format(hasDeposit ? total - deposit : total)"></dd></div>
            </dl>
            <p class="text-[12px] text-slate-500">
                保存后状态是「<span class="font-bold text-slate-700" x-text="hasDeposit ? '待付订金' : '待付款'">待付订金</span>」，只能银行转账。
                <span x-show="total <= 0" class="font-bold text-rose-600">总额要大于 0。</span>
                <span x-show="deposit > total && total > 0" class="font-bold text-rose-600">订金不能超过总额。</span>
            </p>
            <x-admin.switch name="notify_customer" label="发送订单邮件给客户" en="Email the customer" :checked="false"
                            hint="勾上后保存时给客户发一封英文邮件：订单明细、现在要付的金额、付款条款和银行信息。" />
        </x-slot:publish>

        <x-slot:aside>
            @if ($quote)
                <x-admin.side-card title="来自报价单" :badge="$quote->number" :links="[['打开报价单 '.$quote->number, route('admin.quotes.show', $quote)]]">
                    @if ($fromQuote)
                        <p>保存后报价单改为「已成交」，跟进记录里写上订单号，两边的页面互相链接。一张报价单只生成一张订单。</p>
                    @else
                        <p>这张订单是从报价单生成的。</p>
                    @endif
                </x-admin.side-card>
            @endif
            @if ($editing)
                <x-admin.side-card title="订单" :links="[['返回订单 #'.$order->number, route('admin.orders.show', $order)]]">
                    <p>保存时先把这张订单原来占用的库存退回，再按新的明细检查并扣减库存。</p>
                </x-admin.side-card>
            @endif
        </x-slot:aside>
    </x-admin.edit-page>
</x-layouts.admin>
