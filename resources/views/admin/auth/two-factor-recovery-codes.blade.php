<x-layouts.admin-auth title="保存恢复码">
    <div class="space-y-5" x-data="{ copied: false }">
        <p class="text-sm text-slate-300">手机丢失或无法使用验证器时，可以用恢复码登录。每个恢复码只能用一次。<strong class="text-white">离开本页后不会再显示</strong>，请保存到密码管理器或打印出来。</p>

        <ul class="grid grid-cols-2 gap-2 rounded-xl border border-white/10 bg-slate-900/60 p-4 font-mono text-sm text-sky-200" x-ref="codes">
            @foreach ($codes as $code)
                <li class="select-all">{{ $code }}</li>
            @endforeach
        </ul>

        <button type="button" class="w-full rounded-xl border border-white/15 px-4 py-2.5 text-xs font-bold text-slate-200 transition hover:bg-white/10"
                @click="navigator.clipboard.writeText(@js(implode("\n", $codes))).then(() => copied = true)">
            <span x-text="copied ? '已复制到剪贴板' : '复制全部恢复码'">复制全部恢复码</span>
        </button>

        <a href="{{ route('admin.dashboard') }}" class="block w-full rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 px-4 py-3 text-center text-sm font-bold text-white shadow-lg shadow-sky-600/30 transition hover:from-sky-400 hover:to-indigo-500">我已保存，进入后台</a>
    </div>
</x-layouts.admin-auth>
