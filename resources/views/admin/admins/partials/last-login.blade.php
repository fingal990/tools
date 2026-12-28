{{-- 上次登录：相对时间 + IP，悬停显示完整时间和设备。 --}}
@if ($account->last_login_at)
    <span class="block text-slate-700" title="{{ $account->last_login_at->format('Y-m-d H:i:s') }}{{ $account->lastLoginDevice() ? ' · '.$account->lastLoginDevice() : '' }}">{{ $account->last_login_at->diffForHumans() }}</span>
    @if ($account->last_login_ip)
        <span class="block font-mono text-[11px] text-slate-400">{{ $account->last_login_ip }}</span>
    @endif
@else
    <span class="text-slate-400">从未登录</span>
@endif
