@php
    $me = auth('admin')->user();
    $editing = $account->exists;
    $self = $editing && $account->is($me);
    $readonly = $editing && ! $me->can('update', $account);
    $canResetTwoFactor = $editing && $account->hasTwoFactorEnabled() && $me->can('resetTwoFactor', $account);
    $current = (string) old('role_id', $account->role_id);
    $title = $editing ? ($readonly ? '查看员工账号：' : '编辑员工账号：').$account->name : '添加员工账号';
    // 分组序号（先算好，组件属性里不要写 ++，可能被求值不止一次）
    $groups = array_values(array_filter(['account', $readonly ? null : 'password', 'role', $editing ? 'security' : null]));
    $no = fn (string $group) => array_search($group, $groups, true) + 1;
@endphp
<x-layouts.admin :title="$editing ? $account->name : '添加员工账号'">
    <form method="POST" action="{{ $editing ? route('admin.admins.update', $account) : route('admin.admins.store') }}" class="w-full space-y-6">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        @if ($readonly)
            <x-admin.readonly-notice :message="$me->hasPermission(App\Enums\AdminPermission::AdminsUpdate) ? '这个账号的角色权限超出你自己的，你只能查看。' : '你的角色没有编辑员工账号的权限，只能查看。需要修改请联系超级管理员。'" />
        @endif

        <x-admin.page-header :title="$title" :back="route('admin.admins.index')"
                             description="员工用登录邮箱和密码进入后台，能看到哪些菜单、能做哪些操作由角色决定。" />

        <x-admin.settings-panel title="员工账号">
            <fieldset @disabled($readonly) class="min-w-0 space-y-5">
                <x-admin.settings-group :number="$no('account')" title="姓名和登录邮箱">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="name" label="姓名" :value="$account->name" required maxlength="255" />
                        <x-admin.input name="email" label="登录邮箱" type="email" :value="$account->email" required maxlength="255" />
                    </div>
                </x-admin.settings-group>

                @unless ($readonly)
                    <x-admin.settings-group :number="$no('password')" :title="$editing ? '修改密码' : '初始密码'">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-admin.input name="password" label="{{ $editing ? '新密码' : '初始密码' }}" type="password" autocomplete="new-password" :required="! $editing"
                                           :hint="$editing ? '留空表示不修改。' : '至少 8 位，包含字母和数字。请通过安全的方式告诉对方，并提醒登录后修改。'" />
                            <x-admin.input name="password_confirmation" label="再次输入密码" type="password" autocomplete="new-password" :required="! $editing" />
                        </div>
                    </x-admin.settings-group>
                @endunless

                <x-admin.settings-group :number="$no('role')" title="角色和状态" :description="$self ? '不能修改自己的角色和启用状态，以免把自己锁在后台外面。' : '角色决定这个账号能看到哪些菜单、能做哪些操作。'">
                    <div x-data="{ role: @js($current) }" class="space-y-5">
                        <x-admin.field name="role_id" label="角色" required>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($roles as $role)
                                    @php
                                        $assignable = ! $self && ((string) $account->role_id === (string) $role->id || $me->canAssignRole($role));
                                        $reason = match (true) {
                                            $self => null,
                                            $assignable => null,
                                            $role->is_system => '只有超级管理员可以分配',
                                            default => '权限超出你自己的，不能分配',
                                        };
                                    @endphp
                                    <label @class(['relative flex items-start gap-3 rounded-xl border p-4 transition', 'cursor-pointer hover:border-slate-300' => $assignable, 'cursor-not-allowed' => ! $assignable, 'opacity-50' => ! $assignable && ! $self])
                                           :class="role === @js((string) $role->id) ? 'border-sky-400 bg-sky-50 ring-2 ring-sky-100' : 'border-slate-200 bg-white'">
                                        <input type="radio" name="role_id" value="{{ $role->id }}" class="mt-0.5" x-model="role" @checked($current === (string) $role->id) @disabled(! $assignable)>
                                        <span class="min-w-0">
                                            <span class="flex items-center gap-1.5 text-[13px] font-bold text-slate-800">
                                                <span class="h-2 w-2 shrink-0 rounded-full {{ $role->tone('dot') }}"></span>{{ $role->name }}
                                            </span>
                                            @if ($role->description)
                                                <span class="mt-0.5 line-clamp-2 block text-[11px] leading-relaxed text-slate-500">{{ $role->description }}</span>
                                            @endif
                                            <span class="mt-1.5 block text-[11px] font-semibold text-slate-400">{{ count($role->grantedPermissions()) }} 项权限</span>
                                            @if ($reason)
                                                <span class="mt-1 flex items-center gap-1 text-[11px] font-semibold text-amber-700"><x-admin.icon name="lock" class="h-3 w-3" /> {{ $reason }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($self)
                                <input type="hidden" name="role_id" value="{{ $account->role_id }}">
                            @endif
                        </x-admin.field>

                        <div class="rounded-xl border border-slate-200 bg-white" x-data="{ open: false }">
                            <button type="button" class="flex w-full items-center justify-between px-4 py-3 text-xs font-bold text-slate-600 hover:text-slate-900" @click="open = !open" :aria-expanded="open">
                                <span class="inline-flex items-center gap-1.5"><x-admin.icon name="shield" class="h-4 w-4" /> 所选角色的权限</span>
                                <x-admin.icon name="down" class="h-4 w-4 transition" x-bind:class="open && 'rotate-180'" />
                            </button>
                            <div x-show="open" x-collapse x-cloak>
                                @foreach ($roles as $role)
                                    <div x-show="role === @js((string) $role->id)" class="border-t border-slate-200 p-4">
                                        <x-admin.permission-summary :granted="$role->grantedPermissions()" columns="sm:grid-cols-2 lg:grid-cols-3" class="bg-white" />
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            @if ($self)
                                <input type="hidden" name="is_active" value="1">
                            @endif
                            <x-admin.switch name="is_active" label="启用账号" hint="停用后无法登录，已登录的会话也会失效。" :checked="(bool) $account->is_active" :disabled="$self" />
                        </div>
                    </div>
                </x-admin.settings-group>
            </fieldset>

            @if ($editing)
                {{-- 不放在 fieldset 里：只读时有「重置两步验证」权限的管理员也要能用 --}}
                <x-admin.settings-group :number="$no('security')" title="登录与安全" description="每个人在自己的「个人资料与安全」里管理两步验证；员工换手机时，有「重置两步验证」权限的管理员可以在这里替他重置。">
                    <dl class="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 text-[13px] sm:grid-cols-3">
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">两步验证</dt>
                            <dd class="mt-1 text-slate-700">
                                @if ($account->hasTwoFactorEnabled())
                                    已于 {{ $account->two_factor_confirmed_at->format('Y-m-d H:i') }} 绑定验证器 App。
                                @else
                                    还没有绑定验证器 App。{{ config('shop.admin_require_mfa') ? '下次登录时会要求绑定。' : '' }}
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">上次登录</dt>
                            <dd class="mt-1 text-slate-700">@include('admin.admins.partials.last-login', ['account' => $account])</dd>
                        </div>
                        <div>
                            <dt class="text-[11px] font-bold text-slate-400">创建时间</dt>
                            <dd class="mt-1 text-slate-700">{{ $account->created_at?->format('Y-m-d H:i') }}</dd>
                        </div>
                    </dl>
                    @if ($canResetTwoFactor)
                        <div class="mt-4 rounded-xl border border-rose-200 bg-white p-4">
                            <h4 class="mb-2 text-[13px] font-extrabold text-slate-900">重置两步验证</h4>
                            @include('admin.admins.partials.reset-two-factor', ['account' => $account])
                        </div>
                    @endif
                </x-admin.settings-group>
            @endif
        </x-admin.settings-panel>

        <x-admin.form-actions :submit="$editing ? '保存修改' : '添加账号'" :cancel="route('admin.admins.index')" :readonly="$readonly" />
    </form>

    @if ($canResetTwoFactor)
        @include('admin.admins.partials.reset-two-factor-form', ['account' => $account])
    @endif
</x-layouts.admin>
