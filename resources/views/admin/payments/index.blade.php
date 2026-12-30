<x-layouts.admin title="支付方式">
    <div class="w-full space-y-6">
        <x-admin.page-header title="支付方式" description="开启后，顾客在结账页和订单付款页可以选择这种方式付款。密钥在这里填写，用 APP_KEY 加密保存在数据库里；没有填写时使用服务器 .env 里的值。">
            <x-slot:actions>
                <a href="{{ route('admin.settings.edit', ['tab' => 'quote']) }}" class="adm-btn adm-btn-ghost">
                    <x-admin.icon name="receipt" class="h-4 w-4" /> 银行信息（报价单设置）
                </a>
            </x-slot:actions>
        </x-admin.page-header>

        @if ($readonly)
            <x-admin.readonly-notice message="你的角色只能查看支付方式，不能修改开关和密钥，也不能测试。需要修改请联系超级管理员。" />
        @endif

        {{-- 概览：每种方式现在的状态 --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($methods as $method)
                <a href="#payment-{{ $method['code'] }}" class="adm-card group flex flex-col gap-3 rounded-2xl p-5 transition hover:border-sky-300 hover:shadow-md">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-[14px] font-extrabold text-slate-900 group-hover:text-sky-700">{{ $method['name'] }}</span>
                        @if ($method['available'])
                            <x-admin.badge color="success">已开启</x-admin.badge>
                        @elseif (! $method['configured'])
                            <x-admin.badge color="gray">未配置</x-admin.badge>
                        @else
                            <x-admin.badge color="gray">已关闭</x-admin.badge>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-[12px] text-slate-500">
                        @if ($method['mode'])
                            <x-admin.badge :color="$method['mode'][1]">{{ $method['mode'][0] }}</x-admin.badge>
                        @endif
                        <span>{{ $method['available'] ? '结账页显示' : '结账页不显示' }}</span>
                        @if ($method['warnings'] !== [])
                            <span class="inline-flex items-center gap-1 font-semibold text-amber-600"><x-admin.icon name="warn" class="h-3.5 w-3.5" /> {{ count($method['warnings']) }} 个提醒</span>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>

        @foreach ($methods as $method)
            @include('admin.payments.partials.method', ['method' => $method])
        @endforeach
    </div>
</x-layouts.admin>
