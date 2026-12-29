<?php

namespace App\Services\Admin;

use App\Models\Admin;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * 后台两步验证（TOTP，兼容 Google Authenticator / Authy / 1Password 等验证器 App）。
 *
 * 密钥用 APP_KEY 加密存储；恢复码只保存 SHA-256 哈希，每个只能用一次。
 */
class TwoFactorAuthentication
{
    public const RECOVERY_CODE_COUNT = 8;

    /**
     * 会话里记录"本次会话已通过两步验证"的管理员 ID。
     */
    public const SESSION_PASSED = 'admin_two_factor_passed';

    /**
     * 密码已通过、还差两步验证（输入验证码或首次绑定）的登录。完成后才记录「上次登录」。
     */
    public const SESSION_LOGIN_PENDING = 'admin_login_pending';

    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function otpauthUrl(Admin $admin, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $admin->email, $secret);
    }

    public function qrCodeSvg(Admin $admin, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        return $writer->writeString($this->otpauthUrl($admin, $secret));
    }

    /**
     * 校验 6 位验证码。同一个验证码在有效期内只能用一次（防止被截获后重放）。
     */
    public function verify(Admin $admin, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $cacheKey = "admin-two-factor-last-step:{$admin->getKey()}";

        try {
            // 传入上次用过的时间片（没有时为 0），库才会返回本次匹配的时间片。
            $step = $this->google2fa->verifyKeyNewer($secret, $code, (int) Cache::get($cacheKey, 0), 1);
        } catch (Throwable) {
            return false;
        }

        if ($step === false) {
            return false;
        }

        Cache::put($cacheKey, $step, now()->addMinutes(5));

        return true;
    }

    /**
     * 绑定验证器：保存密钥并生成一组新的恢复码，返回明文恢复码（只显示这一次）。
     *
     * @return list<string>
     */
    public function enable(Admin $admin, string $secret): array
    {
        $admin->two_factor_secret = $secret;
        $admin->two_factor_confirmed_at = now();

        return $this->regenerateRecoveryCodes($admin);
    }

    public function disable(Admin $admin): void
    {
        $admin->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(Admin $admin): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $codes[] = Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5));
        }

        $admin->two_factor_recovery_codes = array_map($this->hashRecoveryCode(...), $codes);
        $admin->save();

        return $codes;
    }

    /**
     * 使用一个恢复码登录；用过的恢复码立即作废。
     */
    public function useRecoveryCode(Admin $admin, string $code): bool
    {
        $hash = $this->hashRecoveryCode($code);
        $remaining = [];
        $matched = false;

        foreach ($admin->two_factor_recovery_codes ?? [] as $stored) {
            if (! $matched && hash_equals($stored, $hash)) {
                $matched = true;

                continue;
            }

            $remaining[] = $stored;
        }

        if ($matched) {
            $admin->two_factor_recovery_codes = $remaining;
            $admin->save();
        }

        return $matched;
    }

    public function remainingRecoveryCodes(Admin $admin): int
    {
        return count($admin->two_factor_recovery_codes ?? []);
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::lower(trim($code)));
    }
}
