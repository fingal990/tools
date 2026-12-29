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
 * 管理员自己的资料、密码和两步验证。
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
