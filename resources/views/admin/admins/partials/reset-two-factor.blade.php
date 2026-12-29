{{-- 重置别人的两步验证（需要输入自己的密码）。详情弹窗和编辑页共用。 --}}
<form method="POST" action="{{ route('admin.admins.reset-two-factor', $account) }}" class="space-y-3"
      x-data x-confirm="{ title: '重置两步验证', message: @js('重置后，'.$account->name.' 的验证器 App 和恢复码全部失效。'.(config('shop.admin_require_mfa') ? '对方下次进入后台时必须重新绑定。' : '对方需要在个人资料里重新开启。')), danger: true, confirmText: '重置' }">
    @csrf
    <input type="hidden" name="_account" value="{{ $account->id }}">
    <p class="text-[13px] text-slate-600">员工换了手机或丢失验证器 App 时使用。请先确认对方身份。</p>
    <div class="flex flex-wrap items-end gap-3">
        <x-admin.input name="current_password" label="你的密码" type="password" required bag="resetTwoFactor" autocomplete="current-password"
                       :id="'reset-2fa-'.$account->id" wrapper-class="min-w-[200px] flex-1" />
        <button type="submit" class="adm-btn adm-btn-danger"><x-admin.icon name="refresh" class="h-4 w-4" /> 重置两步验证</button>
    </div>
</form>
