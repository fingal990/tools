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

    protected $table = 'admin_roles';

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
