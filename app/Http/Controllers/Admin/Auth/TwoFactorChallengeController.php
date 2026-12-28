<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 登录后输入验证器 App 里的 6 位验证码（或一次性恢复码）。
 */
class TwoFactorChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(Request $request): View|RedirectResponse
    {
        $admin = $this->admin($request);

        if (! $admin->hasTwoFactorEnabled() || $this->passed($request, $admin)) {
            return redirect()->intended(route('admin.dashboard'));
        }

        return view('admin.auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $admin = $this->admin($request);

        if (! $admin->hasTwoFactorEnabled()) {
            return redirect()->intended(route('admin.dashboard'));
        }

        $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);

        $key = "admin-two-factor|{$admin->getKey()}|{$request->ip()}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'code' => '尝试次数过多，请在 '.RateLimiter::availableIn($key).' 秒后重试。',
            ]);
        }

        $recoveryCode = trim((string) $request->input('recovery_code'));
        $valid = $recoveryCode !== ''
            ? $twoFactor->useRecoveryCode($admin, $recoveryCode)
            : $twoFactor->verify($admin, (string) $admin->two_factor_secret, (string) $request->input('code'));

        if (! $valid) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                $recoveryCode !== '' ? 'recovery_code' : 'code' => $recoveryCode !== '' ? '恢复码无效或已经用过。' : '验证码不正确，请重新输入。',
            ]);
        }

        RateLimiter::clear($key);

        $request->session()->regenerate();
        $request->session()->put(TwoFactorAuthentication::SESSION_PASSED, $admin->getKey());

        if ($request->session()->pull(TwoFactorAuthentication::SESSION_LOGIN_PENDING) === $admin->getKey()) {
            $admin->recordLogin($request);
        }

        if ($recoveryCode !== '') {
            $left = $twoFactor->remainingRecoveryCodes($admin);
            $request->session()->flash('warning', "已使用一个恢复码，还剩 {$left} 个。建议在个人资料里重新生成恢复码。");
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    private function admin(Request $request): Admin
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }

    private function passed(Request $request, Admin $admin): bool
    {
        return $request->session()->get(TwoFactorAuthentication::SESSION_PASSED) === $admin->getKey();
    }
}
