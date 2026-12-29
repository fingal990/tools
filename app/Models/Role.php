<?php

namespace App\Models;

use App\Enums\AdminPermission;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 后台角色。is_system 的是内置超级管理员角色：固定拥有全部权限，不能修改或删除。
 *
 * @property list<string> $permissions
 */
#[Fillable(['key', 'name', 'description', 'color', 'is_system', 'permissions'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    public const COLORS = [
        'primary' => '天蓝',
        'info' => '靛蓝',
        'success' => '绿色',
        'warning' => '橙色',
        'danger' => '红色',
        'gray' => '灰色',
    ];

    /**
     * 颜色 => 圆点 / 图标底色的 Tailwind 类（角色卡片、颜色选择、账号列表）。
     */
    public const TONES = [
        'primary' => ['dot' => 'bg-sky-500', 'tile' => 'bg-sky-50 text-sky-600 ring-sky-100', 'bar' => 'bg-sky-500'],
        'info' => ['dot' => 'bg-indigo-500', 'tile' => 'bg-indigo-50 text-indigo-600 ring-indigo-100', 'bar' => 'bg-indigo-500'],
        'success' => ['dot' => 'bg-emerald-500', 'tile' => 'bg-emerald-50 text-emerald-600 ring-emerald-100', 'bar' => 'bg-emerald-500'],
        'warning' => ['dot' => 'bg-amber-500', 'tile' => 'bg-amber-50 text-amber-600 ring-amber-100', 'bar' => 'bg-amber-500'],
        'danger' => ['dot' => 'bg-rose-500', 'tile' => 'bg-rose-50 text-rose-600 ring-rose-100', 'bar' => 'bg-rose-500'],
        'gray' => ['dot' => 'bg-slate-400', 'tile' => 'bg-slate-100 text-slate-600 ring-slate-200', 'bar' => 'bg-slate-400'],
    ];

    protected $table = 'admin_roles';

    /**
     * @param  'dot'|'tile'|'bar'  $part
     */
    public function tone(string $part): string
    {
        return (self::TONES[$this->color] ?? self::TONES['gray'])[$part];
    }

    /**
     * @return HasMany<Admin, $this>
     */
    public function admins(): HasMany
    {
        return $this->hasMany(Admin::class);
    }

    public function allows(AdminPermission $permission): bool
    {
        return $this->is_system || in_array($permission->value, $this->permissions ?? [], true);
    }

    /**
     * 实际拥有的权限（内置角色是全部）。
     *
     * @return list<string>
     */
    public function grantedPermissions(): array
    {
        return $this->is_system
            ? array_map(fn (AdminPermission $p) => $p->value, AdminPermission::cases())
            : AdminPermission::normalize($this->permissions ?? []);
    }

    /**
     * 占全部权限的百分比，角色卡片的进度条用。
     */
    public function coverage(): int
    {
        return (int) round(count($this->grantedPermissions()) / count(AdminPermission::cases()) * 100);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'permissions' => 'array',
        ];
    }
}
