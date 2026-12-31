{{-- 支付方式页面的一种支付方式：开关和配置（一个表单）、测试。 --}}
@php
    $c = $method['code'];
    $f = fn (string $field) => "{$c}[{$field}]";
    $result = session("payment_test.{$c}");
    // 分组序号（先算好，组件属性里不要写 ++，可能被求值不止一次）
    $groups = array_values(array_filter([
        'switch',
        $method['fields'] !== [] ? 'keys' : null,
        $c === 'stripe' ? 'webhook' : null,
        $c === 'bank_transfer' ? 'bank' : null,
        'test',
    ]));
    $no = fn (string $group) => array_search($group, $groups, true) + 1;
    $fieldMeta = [
        'secret_key' => ['密钥（Secret Key）', '在 Stripe 后台 → 开发者 → API 密钥 里复制「密钥」（Secret key）。测试密钥以 sk_test_ 开头，正式密钥以 sk_live_ 开头。', 'sk_test_51…'],
        'webhook_secret' => ['付款通知签名密钥（Signing secret）', '在 Stripe 后台 → 开发者 → Webhooks 里添加一个端点，网址填下面的「付款通知地址」。保存后在这个端点的页面复制「签名密钥」，以 whsec_ 开头。', 'whsec_…'],
        'client_id' => ['客户端 ID（Client ID）', '在 PayPal Developer 网站 → Apps & Credentials → 你的 App 里复制 Client ID。沙箱（Sandbox）和正式（Live）用的是不同的 App。', 'AbC123…'],
        'client_secret' => ['密钥（Secret）', '同一个 App 页面上的 Secret（点 Show 才会显示）。', ''],
    ];
@endphp

<x-admin.settings-panel :title="$method['name']" :description="$method['summary']" id="payment-{{ $c }}" class="scroll-mt-6">
    <x-slot:actions>
        @if ($method['mode'])
            <x-admin.badge :color="$method['mode'][1]">{{ $method['mode'][0] }}</x-admin.badge>
        @endif
        @if ($method['available'])
            <x-admin.badge color="success">结账页显示中</x-admin.badge>
        @elseif (! $method['configured'])
            <x-admin.badge color="gray">未配置</x-admin.badge>
        @else
            <x-admin.badge color="gray">已关闭</x-admin.badge>
        @endif
    </x-slot:actions>

    @if ($method['warnings'] !== [])
        <ul class="space-y-2">
            @foreach ($method['warnings'] as $warning)
                <li class="flex gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-800">
                    <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0" /> <span>{{ $warning }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('admin.payments.update', $c) }}" class="space-y-5" autocomplete="off">
        @csrf
        @method('PUT')

        <fieldset @disabled($readonly) class="min-w-0 space-y-5">
            <x-admin.settings-group :number="$no('switch')" title="结账页显示">
                <x-admin.switch :name="$f('is_enabled')" :label="'在结账页显示 '.$method['name']" :checked="$method['enabled']"
                                :hint="match ($c) {
                                    'bank_transfer' => '顾客下单时可以选择银行转账。关闭后已下单的转账订单不受影响，仍可在订单页确认收款。',
                                    'fake' => '只在测试网站上显示，正式网站永远不显示。',
                                    default => '关闭后不再给新顾客显示。已经跳转去付款的顾客付完回来，订单照常变成已付款。',
                                }" />
            </x-admin.settings-group>

            @if ($method['fields'] !== [])
                <x-admin.settings-group :number="$no('keys')" title="支付平台密钥" description="输入框不会显示已保存的密钥。留空表示不修改；只有填写了新值或勾选清除时才需要输入你的后台密码。">
                    <div class="grid gap-5 lg:grid-cols-2">
                        @foreach ($method['fields'] as $field => $state)
                            @php([$label, $hint, $placeholder] = $fieldMeta[$field])
                            <div class="min-w-0">
                                <x-admin.input :name="$f($field)" :label="$label" type="password" autocomplete="new-password" spellcheck="false" class="font-mono"
                                               :placeholder="$state['source'] ? '已设置，留空不修改' : $placeholder" :hint="$hint" maxlength="255" />
                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px]">
                                    @if ($state['source'] === 'database')
                                        <span class="inline-flex items-center gap-1.5 text-emerald-700">
                                            <x-admin.icon name="lock" class="h-3.5 w-3.5" /> 已设置：<code class="font-mono font-semibold">{{ $state['masked'] }}</code>（后台填写）
                                        </span>
                                        @unless ($readonly)
                                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-slate-500">
                                                <input type="checkbox" name="{{ $f('clear') }}[]" value="{{ $field }}" @checked(in_array($field, (array) old($c.'.clear', []), true))>
                                                清除后台填写的值{{ $state['has_env'] ? '，改用服务器配置文件里的值' : '' }}
                                            </label>
                                        @endunless
                                    @elseif ($state['source'] === 'env')
                                        <span class="inline-flex items-center gap-1.5 text-slate-600">
                                            <x-admin.icon name="lock" class="h-3.5 w-3.5" /> 已设置：<code class="font-mono font-semibold">{{ $state['masked'] }}</code>（来自服务器配置文件）
                                        </span>
                                    @else
                                        <span class="text-slate-400">未设置</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        @if ($c === 'paypal')
                            <x-admin.select :name="$f('mode')" label="模式" :options="$paypalModes" :value="$method['paypal_mode']"
                                            hint="沙箱用 PayPal 的测试环境，不会真实扣款；正式（Live）会真实收款，要用 Live App 的密钥。" />
                        @endif
                    </div>

                    @unless ($readonly)
                        <div class="mt-5 max-w-md">
                            <x-admin.input :name="$f('current_password')" label="你的后台密码" type="password" autocomplete="current-password"
                                           hint="修改或清除密钥时需要填写，确认是你本人在操作。只拨开关不用填。" />
                        </div>
                    @endunless
                </x-admin.settings-group>
            @endif

            @if ($c === 'stripe')
                <x-admin.settings-group :number="$no('webhook')" title="付款通知（Webhook）" description="顾客付款后，Stripe 会通知这个地址，订单自动变成已付款。即使顾客付完款直接关掉页面也不会漏单。">
                    <dl class="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 text-[13px] lg:grid-cols-3">
                        <div class="min-w-0 lg:col-span-2" x-data="{ copied: false }">
                            <dt class="text-[11px] font-bold text-slate-400">付款通知地址（Endpoint URL）</dt>
                            <dd class="mt-1 flex items-center gap-2">
                                <code class="min-w-0 truncate rounded-lg bg-slate-50 px-2 py-1 font-mono text-[12px] text-slate-700">{{ $webhookUrl }}</code>
                                <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm shrink-0"
                                        @click="navigator.clipboard.writeText(@js($webhookUrl)); copied = true; setTimeout(() => copied = false, 1500)">
                                    <x-admin.icon name="copy" class="h-3.5 w-3.5" /> <span x-text="copied ? '已复制' : '复制'">复制</span>
                                </button>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">最近收到</dt>
                            <dd class="mt-1 font-semibold text-slate-700">{{ $webhookAt ? $webhookAt->timezone(config('app.timezone'))->format('Y-m-d H:i') : '还没有收到' }}</dd>
                        </div>
                        <div class="lg:col-span-3">
                            <dt class="text-[11px] font-bold text-slate-400">需要勾选的事件</dt>
                            <dd class="mt-1 flex flex-wrap gap-1.5 font-mono text-[12px]">
                                <code class="rounded-md bg-slate-100 px-1.5 py-0.5">checkout.session.completed</code>
                                <code class="rounded-md bg-slate-100 px-1.5 py-0.5">checkout.session.async_payment_succeeded</code>
                            </dd>
                        </div>
                    </dl>
                    <p class="adm-hint">在自己电脑上运行的测试网站（localhost）收不到付款通知。网站上线后，在 Stripe 后台这个端点的页面点「发送测试事件」，这里的「最近收到」时间会更新。</p>
                </x-admin.settings-group>
            @endif

            @if ($c === 'bank_transfer')
                <x-admin.settings-group :number="$no('bank')" title="银行信息与付款期限" description="顾客下单后，在订单页和邮件里看到这些银行信息、应付金额和截止日期。">
                    <div class="grid gap-5 lg:grid-cols-2">
                        <div class="min-w-0">
                            <p class="adm-label">银行信息（取自 店铺设置 → 报价单）</p>
                            @if ($bankInfo === [])
                                <p class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-6 text-center text-[13px] text-slate-500">
                                    还没有填写。<a href="{{ route('admin.settings.edit', ['tab' => 'quote']) }}" class="font-bold text-sky-600 hover:underline">去填写银行信息 →</a>
                                </p>
                            @else
                                <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white px-4 text-[13px]">
                                    @foreach ($bankInfo as $row)
                                        <div class="flex justify-between gap-4 py-2">
                                            <dt class="shrink-0 text-slate-500">{{ $row['label'] }}</dt>
                                            <dd class="min-w-0 text-right font-mono font-semibold break-all text-slate-800">{{ $row['value'] }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                                <a href="{{ route('admin.settings.edit', ['tab' => 'quote']) }}" class="mt-2 inline-block text-[12px] font-bold text-sky-600 hover:underline">修改银行信息 →</a>
                            @endif
                        </div>
                        <div class="space-y-5">
                            <div class="grid gap-5 sm:grid-cols-2">
                                <x-admin.input :name="$f('days')" label="付款期限" type="number" min="1" :max="\App\Payments\PaymentSettings::BANK_TRANSFER_MAX_DAYS" :value="$method['options']['days']" suffix="天" required
                                               hint="期限内为顾客保留库存，过期没收到款自动取消订单、释放库存，并邮件通知顾客。" />
                                <x-admin.input :name="$f('remind_hours')" label="到期前多少小时提醒" type="number" min="1" :max="\App\Payments\PaymentSettings::BANK_TRANSFER_MAX_DAYS * 24 - 1" :value="$method['options']['remind_hours']" suffix="小时" required
                                               hint="离付款截止还剩这么多小时、还没收到款时，给顾客发一封付款提醒邮件，同时发到新订单通知邮箱。只发一次，顾客重新选择付款方式、截止时间重新计算后才会再发。" />
                            </div>
                            <x-admin.textarea :name="$f('instructions')" label="付款说明（英文，可选）" :value="$method['options']['instructions']" rows="3" maxlength="1000"
                                              placeholder="Please include the order number in the transfer reference. Bank charges are paid by the buyer." />
                        </div>
                    </div>
                </x-admin.settings-group>
            @endif
        </fieldset>

        @unless ($readonly)
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-[12px] text-slate-400">
                    @if ($method['updated_at'])
                        上次修改：{{ $method['updated_by'] ?? '—' }} · {{ $method['updated_at']->timezone(config('app.timezone'))->format('Y-m-d H:i') }}
                    @else
                        还没有在后台保存过，现在使用服务器配置文件里的设置。
                    @endif
                </p>
                <button type="submit" class="adm-btn adm-btn-primary">保存 {{ $method['name'] }} 设置</button>
            </div>
        @endunless
    </form>

    {{-- 测试 --}}
    <x-admin.settings-group :number="$no('test')" title="测试"
                            :description="match ($c) {
                                'stripe' => '「测试连接」用当前密钥读取一次 Stripe 账户信息，不产生费用。「测试付款」在 Stripe 测试模式下付 1.00，用测试卡 4242 4242 4242 4242（任意未来日期和 CVC），不会创建订单。',
                                'paypal' => '「测试连接」用当前密钥向 PayPal 申请一次访问令牌，不产生费用。「测试付款」在沙箱模式下付 1.00，用沙箱买家账号登录付款，不会创建订单。',
                                'bank_transfer' => '检查银行信息有没有填写，以及顾客会看到的付款期限。',
                                default => '检查测试支付在当前环境下能不能用。',
                            }">
        @if ($result)
            <div role="status" @class([
                'mb-4 rounded-xl border px-4 py-3 text-[13px]',
                'border-emerald-200 bg-emerald-50 text-emerald-800' => $result['ok'],
                'border-rose-200 bg-rose-50 text-rose-800' => ! $result['ok'],
            ])>
                <p class="flex items-start gap-2 font-bold">
                    <x-admin.icon :name="$result['ok'] ? 'check-circle' : 'warn'" class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ $result['kind'] }}：{{ $result['title'] }}</span>
                </p>
                @if ($result['details'] !== [])
                    <dl class="mt-2 grid gap-x-6 gap-y-1 pl-6 sm:grid-cols-[9rem_minmax(0,1fr)]">
                        @foreach ($result['details'] as [$label, $value])
                            <dt class="opacity-70">{{ $label }}</dt>
                            <dd class="min-w-0 break-words font-medium">{{ $value }}</dd>
                        @endforeach
                    </dl>
                @endif
            </div>
        @endif

        @if ($readonly)
            <p class="text-[13px] text-slate-500">需要编辑权限才能测试。</p>
        @else
            <div class="flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('admin.payments.test-connection', $c) }}">
                    @csrf
                    <button type="submit" class="adm-btn adm-btn-secondary">
                        <x-admin.icon name="bolt" class="h-4 w-4" /> {{ in_array($c, ['stripe', 'paypal'], true) ? '测试连接' : '检查配置' }}
                    </button>
                </form>
                @if (in_array($c, ['stripe', 'paypal'], true))
                    <form method="POST" action="{{ route('admin.payments.test-payment', $c) }}">
                        @csrf
                        <button type="submit" class="adm-btn adm-btn-secondary" @disabled($method['test_payment_blocker'])>
                            <x-admin.icon name="money" class="h-4 w-4" /> 测试付款 1.00
                        </button>
                    </form>
                    @if ($method['test_payment_blocker'])
                        <span class="text-[12px] text-slate-400">{{ $method['test_payment_blocker'] }}</span>
                    @endif
                @endif
                <span class="text-[12px] text-slate-400">测试用的是已保存的设置，改了密钥请先保存。</span>
            </div>
        @endif
    </x-admin.settings-group>
</x-admin.settings-panel>
