<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 已绑定验证器的管理员，每次登录（包括"保持登录"自动登录）都要先输入验证码；
 * config('shop.admin_require_mfa') 打开时，还没绑定的管理员必须先绑定。
 */
class EnsureAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if (! $admin instanceof Admin) {
            return $next($request);
        }

        if ($admin->hasTwoFactorEnabled()) {
            if ($request->session()->get(TwoFactorAuthentication::SESSION_PASSED) === $admin->getKey()) {
                return $next($request);
            }

            return $this->deny($request, 'admin.two-factor.challenge', '请先输入两步验证码。');
        }

        if (config('shop.admin_require_mfa')) {
            return $this->deny($request, 'admin.two-factor.setup', '请先绑定验证器 App，开启两步验证。');
        }

        return $next($request);
    }

    private function deny(Request $request, string $route, string $message): Response
    {
        if ($request->expectsJson()) {
            abort(403, $message);
        }

        return redirect()->guest(route($route));
    }
}
