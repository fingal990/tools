<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Admin\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 绑定 / 更换 / 关闭验证器 App，以及生成恢复码。
 */
class TwoFactorSetupController extends Controller
{
    private const SESSION_SECRET = 'admin_two_factor_setup_secret';

    private const SESSION_CODES = 'admin_two_factor_recovery_codes';

    public function create(Request $request, TwoFactorAuthentication $twoFactor): View|RedirectResponse
    {
        $admin = $this->admin($request);

        if ($redirect = $this->requirePassedChallenge($request, $admin)) {
            return $redirect;
        }

        $secret = $request->session()->get(self::SESSION_SECRET);

        if (! is_string($secret) || $secret === '') {
            $secret = $twoFactor->generateSecret();
            $request->session()->put(self::SESSION_SECRET, $secret);
        }

        return view('admin.auth.two-factor-setup', [
            'admin' => $admin,
            'secret' => $secret,
            'qrCode' => $twoFactor->qrCodeSvg($admin, $secret),
            'required' => (bool) config('shop.admin_require_mfa'),
        ]);
    }

    public function store(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $admin = $this->admin($request);

        if ($redirect = $this->requirePassedChallenge($request, $admin)) {
            return $redirect;
        }

        $request->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => '验证码']);

        $secret = $request->session()->get(self::SESSION_SECRET);

        if (! is_string($secret) || ! $twoFactor->verify($admin, $secret, (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => '验证码不正确，请确认手机时间准确后重新输入。']);
        }

        $codes = $twoFactor->enable($admin, $secret);

        $request->session()->forget(self::SESSION_SECRET);
        $request->session()->put(TwoFactorAuthentication::SESSION_PASSED, $admin->getKey());
        $request->session()->flash(self::SESSION_CODES, $codes);

        // 登录时被要求先绑定验证器：绑定成功才算完成登录
        if ($request->session()->pull(TwoFactorAuthentication::SESSION_LOGIN_PENDING) === $admin->getKey()) {
            $admin->recordLogin($request);
        }

        return redirect()->route('admin.two-factor.recovery-codes');
    }

    /**
     * 恢复码只在生成后显示一次。
     */
    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get(self::SESSION_CODES);

        if (! is_array($codes) || $codes === []) {
            return redirect()->route('admin.profile.edit');
        }

        return view('admin.auth.two-factor-recovery-codes', ['codes' => $codes]);
    }

    public function regenerate(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $admin = $this->admin($request);
        $this->confirmPassword($request);

        abort_unless($admin->hasTwoFactorEnabled(), 404);

        $request->session()->flash(self::SESSION_CODES, $twoFactor->regenerateRecoveryCodes($admin));

        return redirect()->route('admin.two-factor.recovery-codes');
    }

    public function destroy(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $admin = $this->admin($request);
        $this->confirmPassword($request);

        if (config('shop.admin_require_mfa')) {
            return back()->with('error', '本店要求所有管理员开启两步验证，不能关闭。如需更换手机，请重新绑定验证器。');
        }

        $twoFactor->disable($admin);
        $request->session()->forget(TwoFactorAuthentication::SESSION_PASSED);

        return back()->with('success', '已关闭两步验证。');
    }

    private function admin(Request $request): Admin
    {
        $admin = $request->user('admin');
        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }

    /**
     * 已绑定但本次会话还没通过验证码时，不能更换验证器（否则拿到密码就能绕过两步验证）。
     */
    private function requirePassedChallenge(Request $request, Admin $admin): ?RedirectResponse
    {
        if ($admin->hasTwoFactorEnabled() && $request->session()->get(TwoFactorAuthentication::SESSION_PASSED) !== $admin->getKey()) {
            return redirect()->route('admin.two-factor.challenge');
        }

        return null;
    }

    private function confirmPassword(Request $request): void
    {
        $request->validateWithBag('twoFactor',
            ['current_password' => ['required', 'current_password:admin']],
            ['current_password.current_password' => '当前密码不正确。'],
            ['current_password' => '当前密码'],
        );
    }
}
