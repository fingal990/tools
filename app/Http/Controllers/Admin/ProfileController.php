<?php

namespace App\Http\Controllers\Admin;

use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * 管理员自己的资料、密码、两步验证和暂停接单（「接收新线索」只能在员工账号里由能管理账号的人打开）。
 */
class ProfileController extends AdminController
{
    public function edit(TwoFactorAuthentication $twoFactor): View
    {
        $admin = $this->admin();

        return view('admin.profile.edit', [
            'admin' => $admin,
            'recoveryCodesLeft' => $twoFactor->remainingRecoveryCodes($admin),
            'mfaRequired' => (bool) config('shop.admin_require_mfa'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $admin = $this->admin();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(Admin::class)->ignore($admin->id)],
        ], [], ['name' => '姓名', 'email' => '邮箱']);

        $admin->update($data);

        return back()->with('success', '个人资料已保存。');
    }

    /**
     * 请假时暂停接单：新线索暂时不轮到自己，已经分给自己的不变。
     */
    public function updateLeads(Request $request): RedirectResponse
    {
        $data = $request->validate(['leads_paused' => ['required', 'boolean']], [], ['leads_paused' => '暂停接单']);

        $paused = (bool) $data['leads_paused'];
        $this->admin()->update(['leads_paused' => $paused]);

        return back()->with('success', $paused ? '已暂停接单，新线索不会再分给你。' : '已恢复接单。');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $admin = $this->admin();

        $data = $request->validate([
            'current_password' => ['required', 'current_password:admin'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'current_password.current_password' => '当前密码不正确。',
        ], [
            'current_password' => '当前密码',
            'password' => '新密码',
        ]);

        $admin->update(['password' => $data['password']]);

        // 其他设备上的登录随之失效，当前会话保持登录。
        Auth::guard('admin')->logoutOtherDevices($data['password']);

        return back()->with('success', '密码已修改，其他设备上的登录已退出。');
    }
}
