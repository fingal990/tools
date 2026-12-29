@php
    $editing = $customer->exists;
    $mode = old('password_mode', 'invite');
@endphp

<x-layouts.admin :title="$editing ? '编辑客户：'.$customer->name : '添加客户'">
    <form method="POST" action="{{ $editing ? route('admin.customers.update', $customer) : route('admin.customers.store') }}" class="w-full space-y-6" autocomplete="off"
          x-data="{ mode: @js($mode) }">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-admin.page-header :title="$editing ? '编辑客户：'.$customer->name : '添加客户'"
                             :description="$editing ? '修改客户资料和账号状态。管理员看不到、也不能修改客户密码；需要时在客户详情页发送重置密码邮件。' : '给客户开一个前台账号，例如展会上认识的经销商或线下成交的老客户。客户登录后可以查看订单和报价单，结账更快。'"
                             :back="$editing ? route('admin.customers.show', $customer) : route('admin.customers.index')">
            <x-slot:actions>
                <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加客户' }}</button>
            </x-slot:actions>
        </x-admin.page-header>

        <x-admin.settings-panel title="客户资料" description="姓名、邮箱、电话、公司和国家在客户详情页显示，邮箱是客户登录用的账号。内部备注只有后台能看到。">
            <x-admin.settings-group number="1" title="基本信息">
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <x-admin.input name="name" label="姓名" :value="$customer->name" required maxlength="255" />
                    <x-admin.input name="email" label="邮箱（登录账号）" type="email" :value="$customer->email" required maxlength="255"
                                   :hint="$editing ? '改了邮箱后，客户需要重新确认新邮箱。' : null" />
                    <x-admin.input name="phone" label="电话" type="tel" :value="$customer->phone" maxlength="32" placeholder="+1 415 555 0100" />
                    <x-admin.input name="company" label="公司" :value="$customer->company" maxlength="255" />
                    <x-admin.combobox name="country_code" label="国家 / 地区" :options="$countries" :value="$customer->country_code" placeholder="选择国家" />
                </div>
            </x-admin.settings-group>

            <x-admin.settings-group number="2" title="内部备注" description="只在后台显示，客户看不到。例如客户来源、跟进记录、特殊价格约定。">
                <x-admin.textarea name="admin_note" :value="$customer->admin_note" rows="3" maxlength="2000" placeholder="例如：2027 迪拜展会认识的经销商，主要采购 P3.91 租赁屏。" />
            </x-admin.settings-group>

            @if ($editing)
                <x-admin.settings-group number="3" title="账号状态">
                    <x-admin.switch name="is_active" label="启用账号" :checked="$customer->isActive()"
                                    hint="关闭后客户不能登录前台，已登录的会被退出；订单、地址和报价单都会保留。停用不阻止对方用同一个邮箱以游客身份下单。" />
                    <dl class="mt-4 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 text-[13px] sm:grid-cols-3">
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">密码</dt>
                            <dd class="mt-0.5 text-slate-700">{{ $customer->hasPendingInvitation() ? '还没有设置（邀请待接受）' : '客户自己设置的，后台看不到' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">邮箱确认</dt>
                            <dd class="mt-0.5 text-slate-700">{{ $customer->email_verified_at?->format('Y-m-d H:i') ?? '未确认' }}</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">创建时间</dt>
                            <dd class="mt-0.5 text-slate-700">{{ $customer->created_at?->format('Y-m-d H:i') }}</dd>
                        </div>
                    </dl>
                </x-admin.settings-group>
            @else
                <x-admin.settings-group number="3" title="账号密码" description="管理员看不到客户的密码。推荐发邀请邮件，让客户自己设置。">
                    <x-admin.field name="password_mode">
                        <div class="grid gap-3 lg:grid-cols-2">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white p-4 transition"
                                   :class="mode === 'invite' ? 'border-sky-400 ring-2 ring-sky-100' : 'border-slate-200 hover:border-slate-300'">
                                <input type="radio" name="password_mode" value="invite" class="mt-0.5" x-model="mode" @checked($mode === 'invite')>
                                <span>
                                    <span class="block text-[13px] font-bold text-slate-800">发送邀请邮件（推荐）</span>
                                    <span class="mt-0.5 block text-[12px] leading-relaxed text-slate-500">客户收到一封英文邮件，点链接自己设置密码，链接 7 天有效。设置好密码时邮箱也就确认了。</span>
                                </span>
                            </label>
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white p-4 transition"
                                   :class="mode === 'password' ? 'border-sky-400 ring-2 ring-sky-100' : 'border-slate-200 hover:border-slate-300'">
                                <input type="radio" name="password_mode" value="password" class="mt-0.5" x-model="mode" @checked($mode === 'password')>
                                <span>
                                    <span class="block text-[13px] font-bold text-slate-800">设置初始密码</span>
                                    <span class="mt-0.5 block text-[12px] leading-relaxed text-slate-500">适合当面开户。你设置一个密码再告诉客户，邮箱直接标记为已确认。提醒客户登录后修改密码。</span>
                                </span>
                            </label>
                        </div>
                    </x-admin.field>

                    <div x-show="mode === 'password'" @if ($mode !== 'password') x-cloak @endif class="mt-5 space-y-4">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-admin.input name="password" label="初始密码" type="password" autocomplete="new-password" hint="至少 8 位，正式站点还要包含字母和数字。" />
                            <x-admin.input name="password_confirmation" label="再次输入密码" type="password" autocomplete="new-password" />
                        </div>
                        <label class="flex items-start gap-2 text-[13px] text-slate-700">
                            <input type="hidden" name="send_welcome" value="0">
                            <input type="checkbox" name="send_welcome" value="1" class="mt-0.5" @checked(old('send_welcome'))>
                            <span>给客户发开户通知邮件<span class="block text-[12px] text-slate-400">邮件告诉客户账号已开通、登录地址和忘记密码的方法，不包含密码。</span></span>
                        </label>
                    </div>
                </x-admin.settings-group>
            @endif
        </x-admin.settings-panel>

        <div class="flex justify-end gap-2">
            <a href="{{ $editing ? route('admin.customers.show', $customer) : route('admin.customers.index') }}" class="adm-btn adm-btn-secondary">取消</a>
            <button type="submit" class="adm-btn adm-btn-primary">{{ $editing ? '保存修改' : '添加客户' }}</button>
        </div>
    </form>
</x-layouts.admin>
