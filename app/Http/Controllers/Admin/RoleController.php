<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Requests\Admin\RoleRequest;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 角色与权限。内置的超级管理员角色只能查看；正在使用的角色不能删除。
 */
class RoleController extends AdminController
{
    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        return view('admin.roles.index', [
            'roles' => Role::query()->withCount('admins')->orderByDesc('is_system')->orderBy('id')->get(),
        ]);
    }

    /**
     * ?from={id} 复制已有角色的权限（只复制自己能授予的部分）。
     */
    public function create(Request $request): View
    {
        $this->authorize('create', Role::class);

        $role = new Role(['color' => 'gray', 'permissions' => []]);
        $source = $request->filled('from') ? Role::query()->find((int) $request->query('from')) : null;

        if ($source) {
            $role->fill([
                'name' => mb_substr($source->name, 0, 45).' 副本',
                'description' => $source->description,
                'color' => $source->is_system ? 'gray' : $source->color,
                'permissions' => $this->grantable($source->grantedPermissions()),
            ]);
        }

        return $this->form($role, $source);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $role = Role::query()->create($request->roleData());

        return redirect()->route('admin.roles.index')->with('success', "已添加角色「{$role->name}」。");
    }

    public function edit(Role $role): View
    {
        $this->authorize('view', $role);

        return $this->form($role);
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $role->update($request->roleData());

        return redirect()->route('admin.roles.edit', $role)->with('success', "角色「{$role->name}」已保存，使用这个角色的账号立即按新权限生效。");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('delete', $role);

        if (($count = $role->admins()->count()) > 0) {
            return back()->with('error', "有 {$count} 个账号正在使用这个角色，请先给他们换一个角色再删除。");
        }

        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', "角色「{$role->name}」已删除。");
    }

    private function form(Role $role, ?Role $source = null): View
    {
        $admin = $this->admin();
        $all = array_map(fn (AdminPermission $p) => $p->value, AdminPermission::cases());

        // 「从已有角色复制」下拉：其他角色 => 权限
        $presets = Role::query()->when($role->exists, fn ($q) => $q->whereKeyNot($role->id))->orderByDesc('is_system')->orderBy('id')->get()
            ->mapWithKeys(fn (Role $r) => [$r->name => $r->grantedPermissions()])
            ->all();

        return view('admin.roles.form', [
            'role' => $role,
            'source' => $source,
            'selected' => $role->is_system ? $all : AdminPermission::normalize($role->permissions ?? []),
            'grantable' => $admin->isOwner() ? null : $this->grantable($all),
            'presets' => $presets,
            'adminCount' => $role->exists ? $role->admins()->count() : 0,
        ]);
    }

    /**
     * 当前管理员能授予的权限。
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function grantable(array $permissions): array
    {
        $admin = $this->admin();

        return array_values(array_filter($permissions, fn (string $value) => $admin->canGrant([$value])));
    }
}
