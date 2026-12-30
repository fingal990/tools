{{--
    重置别人的两步验证（需要输入自己的密码）。详情弹窗和编辑页共用。
    这里只有说明、密码框和按钮，用 form 属性提交到 partials.reset-two-factor-form 输出的隐藏表单（确认弹窗在那里）。
    编辑页里这些控件在主表单里面，表单不能嵌套，所以隐藏表单要放在主表单外面。
--}}
@php($formId = 'reset-2fa-form-'.$account->id)
<div class="space-y-3">
    <p class="text-[13px] text-slate-600">员工换了手机或丢失验证器 App 时使用。请先确认对方身份。</p>
    <div class="flex flex-wrap items-end gap-3">
        <x-admin.input name="current_password" label="你的密码" type="password" required bag="resetTwoFactor" autocomplete="current-password"
                       :id="'reset-2fa-'.$account->id" :form="$formId" wrapper-class="min-w-[200px] flex-1" />
        <button type="submit" form="{{ $formId }}" class="adm-btn adm-btn-danger"><x-admin.icon name="refresh" class="h-4 w-4" /> 重置两步验证</button>
    </div>
</div>
