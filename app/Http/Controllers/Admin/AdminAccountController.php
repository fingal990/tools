<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Role;
use App\Services\Admin\TwoFactorAuthentication;
use App\Support\Admin\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 管理员账号（含「接收新线索」「暂停接单」，见 LeadAssigner）。
 * - 不能修改自己的角色和启用状态，也不能删除自己，避免把自己锁在外面；
 * - 只能分配自己有权分配的角色（Admin::canAssignRole）；
 * - 至少保留一个启用的超级管理员。
 */
class AdminAccountController extends AdminController
{
    private const LAST_OWNER = '至少需要保留一个启用的超级管理员。';

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Admin::class);

        $list = ListQuery::for(Admin::query()->with('role'), $request)
            ->search(['name', 'email'])
            ->filter('role', fn (Builder $q, mixed $v) => $q->where('role_id', (int) $v))
            ->filter('status', fn (Builder $q, mixed $v) => $q->where('is_active', $v === 'active'))
            ->filter('mfa', fn (Builder $q, mixed $v) => $v === 'on'
                ? $q->whereNotNull('two_factor_secret')->whereNotNull('two_factor_confirmed_at')
                : $q->where(fn (Builder $q) => $q->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at')))
            ->sorts(['name' => 'name', 'login' => 'last_login_at', 'created' => 'created_at'], default: 'created');

        return view('admin.admins.index', [
            'admins' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
            'roles' => $this->roles(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Admin::class);

        $roles = $this->roles();
        $default = $roles->firstWhere('key', RolePreset::Manager->value);
        $default = $default && $this->admin()->canAssignRole($default) ? $default : $roles->first(fn (Role $r) => $this->admin()->canAssignRole($r));

        return view('admin.admins.form', ['account' => new Admin(['is_active' => true, 'role_id' => $default?->id]), 'roles' => $roles]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Admin::class);

        $data = $this->validated($request, null);
        Admin::query()->create($data);

        return redirect()->route('admin.admins.index')->with('success', "已添加管理员 {$data['email']}。");
    }

    public function edit(Admin $account): View
    {
        $this->authorize('view', $account);

        return view('admin.admins.form', ['account' => $account, 'roles' => $this->roles()]);
    }

    public function update(Request $request, Admin $account): RedirectResponse
    {
        $this->authorize('update', $account);

        $data = $this->validated($request, $account);

        // 编辑自己时角色和启用状态保持不变
        if ($account->is($this->admin())) {
            unset($data['role_id'], $data['is_active']);
        } else {
            $this->keepAnOwner($account, (int) $data['role_id'], (bool) $data['is_active']);
        }

        $account->update($data);

        return redirect()->route('admin.admins.edit', $account)->with('success', '管理员账号已保存。');
    }

    public function destroy(Admin $account): RedirectResponse
    {
        $this->authorize('delete', $account);

        if ($this->isLastActiveOwner($account)) {
            return back()->with('error', self::LAST_OWNER);
        }

        $account->delete();

        return redirect()->route('admin.admins.index')->with('success', '管理员账号已删除。');
    }

    /**
     * 员工换了手机或丢了验证器时，由有权限的管理员重置（需要输入自己的密码确认）。
     */
    public function resetTwoFactor(Request $request, Admin $account, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $this->authorize('resetTwoFactor', $account);

        $request->validateWithBag('resetTwoFactor',
            ['current_password' => ['required', 'current_password:admin']],
            ['current_password.current_password' => '你的密码不正确。'],
            ['current_password' => '你的密码'],
        );

        if (! $account->hasTwoFactorEnabled()) {
            return back()->with('error', "{$account->name} 还没有开启两步验证。");
        }

        $twoFactor->disable($account);

        return back()->with('success', config('shop.admin_require_mfa')
            ? "已重置 {$account->name} 的两步验证，对方下次进入后台时需要重新绑定验证器 App。"
            : "已重置 {$account->name} 的两步验证，对方可以在个人资料里重新开启。");
    }

    /**
     * @return Collection<int, Role>
     */
    private function roles(): Collection
    {
        return Role::query()->orderByDesc('is_system')->orderBy('id')->get();
    }

    /**
     * 停用或降级后，如果没有其他启用的超级管理员，就拒绝。
     */
    private function keepAnOwner(Admin $account, int $roleId, bool $active): void
    {
        $staysOwner = $active && (bool) Role::query()->whereKey($roleId)->value('is_system');

        if (! $staysOwner && $this->isLastActiveOwner($account)) {
            throw ValidationException::withMessages(['role_id' => self::LAST_OWNER]);
        }
    }

    private function isLastActiveOwner(Admin $account): bool
    {
        if (! $account->is_active || ! $account->isOwner()) {
            return false;
        }

        return ! Admin::query()
            ->whereKeyNot($account->id)
            ->where('is_active', true)
            ->whereHas('role', fn (Builder $q) => $q->where('is_system', true))
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Admin $account): array
    {
        $self = $account !== null && $account->is($this->admin());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(Admin::class)->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'role_id' => $self ? ['nullable'] : ['required', 'integer', Rule::exists(Role::class, 'id'), function (string $attribute, mixed $value, \Closure $fail) use ($account): void {
                $role = Role::query()->find((int) $value);

                // 保持原角色不算「分配」，其余必须是自己能分配的角色
                if ($role && (int) $account?->role_id !== $role->id && ! $this->admin()->canAssignRole($role)) {
                    $fail($role->is_system ? '只有超级管理员可以分配超级管理员角色。' : '不能分配权限超出你自己的角色。');
                }
            }],
            'is_active' => ['boolean'],
            'receives_leads' => ['sometimes', 'boolean'],
            'leads_paused' => ['sometimes', 'boolean'],
        ], [], [
            'name' => '姓名',
            'email' => '登录邮箱',
            'password' => '密码',
            'role_id' => '角色',
            'is_active' => '启用账号',
            'receives_leads' => '接收新线索',
            'leads_paused' => '暂停接单',
        ]);

        $data['is_active'] = $request->boolean('is_active');
        foreach (['receives_leads', 'leads_paused'] as $switch) {
            if (array_key_exists($switch, $data)) {
                $data[$switch] = (bool) $data[$switch];
            }
        }

        // 编辑时密码留空表示不修改
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        return $data;
    }
}
