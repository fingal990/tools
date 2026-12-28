<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        // 只在本地开发环境预填账号密码，生产环境登录页永远是空的
        $prefill = app()->isLocal() ? config('shop.admin_login_prefill') : [];

        return view('admin.auth.login', [
            'prefillEmail' => (string) ($prefill['email'] ?? ''),
            'prefillPassword' => (string) ($prefill['password'] ?? ''),
        ]);
    }

    public function store(AdminLoginRequest $request): RedirectResponse
    {
        $admin = $request->authenticate();

        Auth::guard('admin')->login($admin, $request->boolean('remember'));
        $request->session()->regenerate();

        // 原来要打开的页面（url.intended）保留到通过两步验证之后；「上次登录」也等那时再记录。
        if ($admin->hasTwoFactorEnabled() || config('shop.admin_require_mfa')) {
            $request->session()->put(TwoFactorAuthentication::SESSION_LOGIN_PENDING, $admin->getKey());

            return redirect()->route($admin->hasTwoFactorEnabled() ? 'admin.two-factor.challenge' : 'admin.two-factor.setup');
        }

        $admin->recordLogin($request);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
