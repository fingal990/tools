<?php

namespace App\Models;

use App\Enums\AdminPermission;
use Database\Factories\AdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Back-office staff account. Kept separate from storefront customers (User).
 *
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes SHA-256 hashes of the unused recovery codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property Carbon|null $last_login_at
 * @property bool $receives_leads 在「接收新线索」名单里：前台新询盘和第一次提交的报价单轮流分配给这些人（LeadAssigner）
 * @property bool $leads_paused 暂停接单（请假）：暂时不分新线索
 * @property Carbon|null $last_lead_assigned_at 上次自动分到线索的时间，轮流分配按它排队
 */
#[Fillable(['name', 'email', 'password', 'is_active', 'role_id', 'receives_leads', 'leads_paused'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class Admin extends Authenticatable
{
    /** @use HasFactory<AdminFactory> */
    use HasFactory, Notifiable;

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * 停用的账号没有任何权限；内置超级管理员角色拥有全部权限；其他人看所属角色。
     */
    public function hasPermission(AdminPermission $permission): bool
    {
        return $this->is_active && $this->role !== null && $this->role->allows($permission);
    }

    public function isOwner(): bool
    {
        return $this->role !== null && $this->role->is_system;
    }

    /**
     * 能否把这个角色分配给别人：只有超级管理员能分配超级管理员角色；
     * 其他人只能分配权限不超过自己的角色。
     */
    public function canAssignRole(Role $role): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        if ($role->is_system) {
            return false;
        }

        return $this->canGrant($role->grantedPermissions());
    }

    /**
     * 是否拥有这些权限的全部（不能把自己没有的权限授给别人）。
     *
     * @param  iterable<string|AdminPermission>  $permissions
     */
    public function canGrant(iterable $permissions): bool
    {
        foreach ($permissions as $permission) {
            $permission = $permission instanceof AdminPermission ? $permission : AdminPermission::tryFrom((string) $permission);

            if ($permission === null || ! $this->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    /**
     * 完整登录成功（密码和需要时的两步验证都通过）后记录时间、IP 和浏览器。
     */
    public function recordLogin(Request $request): void
    {
        $this->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
            'last_login_user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ])->saveQuietly();
    }

    /**
     * 「Chrome · macOS」这种简短的设备说明。
     */
    public function lastLoginDevice(): ?string
    {
        $agent = (string) $this->last_login_user_agent;

        if ($agent === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => '其他浏览器',
        };

        $system = match (true) {
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => '未知系统',
        };

        return "{$browser} · {$system}";
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'receives_leads' => 'boolean',
            'leads_paused' => 'boolean',
            'last_lead_assigned_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
