<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Role;
use App\Support\Admin\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * 管理员账号（只有 Owner 可以管理）。不能修改自己的角色和启用状态，也不能删除自己，避免把自己锁在外面。
 */
class AdminAccountController extends AdminController
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Admin::class);

        $list = ListQuery::for(Admin::query(), $request)
            ->search(['name', 'email'])
            ->filter('role', fn ($q, mixed $v) => $q->where('role_id', (int) $v))
            ->sorts(['name' => 'name', 'created' => 'created_at'], default: 'created');

        return view('admin.admins.index', [
            'admins' => $list->paginate(),
            'sort' => [$list->sortKey(), $list->sortDirection()],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Admin::class);

        return view('admin.admins.form', ['account' => new Admin(['is_active' => true, 'role_id' => Role::query()->where('key', RolePreset::Manager->value)->value('id')])]);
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
        $this->authorize('update', $account);

        return view('admin.admins.form', ['account' => $account]);
    }

    public function update(Request $request, Admin $account): RedirectResponse
    {
        $this->authorize('update', $account);

        $data = $this->validated($request, $account);

        // 编辑自己时角色和启用状态保持不变
        if ($account->is($this->admin())) {
            unset($data['role_id'], $data['is_active']);
        }

        $account->update($data);

        return redirect()->route('admin.admins.edit', $account)->with('success', '管理员账号已保存。');
    }

    public function destroy(Admin $account): RedirectResponse
    {
        $this->authorize('delete', $account);

        $account->delete();

        return redirect()->route('admin.admins.index')->with('success', '管理员账号已删除。');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Admin $account): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(Admin::class)->ignore($account?->id)],
            'password' => [$account ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'role_id' => ['required', 'integer', Rule::exists(Role::class, 'id')],
            'is_active' => ['boolean'],
        ], [], [
            'name' => '姓名',
            'email' => '登录邮箱',
            'password' => '密码',
            'role_id' => '角色',
        ]);

        $data['is_active'] = $request->boolean('is_active');

        // 编辑时密码留空表示不修改
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        return $data;
    }
}
