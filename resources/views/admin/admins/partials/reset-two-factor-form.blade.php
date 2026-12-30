{{-- 重置两步验证的隐藏表单，提交前弹出确认框。控件在 partials.reset-two-factor 里，用 form 属性关联到这里。 --}}
<form id="reset-2fa-form-{{ $account->id }}" method="POST" action="{{ route('admin.admins.reset-two-factor', $account) }}" class="hidden"
      x-data x-confirm="{ title: '重置两步验证', message: @js('重置后，'.$account->name.' 的验证器 App 和恢复码全部失效。'.(config('shop.admin_require_mfa') ? '对方下次进入后台时必须重新绑定。' : '对方需要在个人资料里重新开启。')), danger: true, confirmText: '重置' }">
    @csrf
    <input type="hidden" name="_account" value="{{ $account->id }}">
</form>
