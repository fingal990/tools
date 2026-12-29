<?php

namespace App\Http\Requests\Admin;

use App\Models\Admin;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminLoginRequest extends FormRequest
{
    /**
     * 同一邮箱 + IP 允许连续失败的次数，超过后锁定一段时间。
     */
    private const MAX_ATTEMPTS = 5;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['email' => '邮箱', 'password' => '密码'];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): Admin
    {
        $this->ensureIsNotRateLimited();

        $guard = Auth::guard('admin');

        if (! $guard->validate($this->only('email', 'password'))) {
            RateLimiter::hit($this->throttleKey(), 60);

            throw ValidationException::withMessages(['email' => '邮箱或密码不正确。']);
        }

        /** @var Admin $admin */
        $admin = Admin::query()->where('email', $this->string('email'))->firstOrFail();

        if (! $admin->is_active) {
            throw ValidationException::withMessages(['email' => '该账号已停用，请联系店铺管理员。']);
        }

        RateLimiter::clear($this->throttleKey());

        return $admin;
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => "登录尝试次数过多，请在 {$seconds} 秒后重试。",
        ]);
    }

    private function throttleKey(): string
    {
        return 'admin-login|'.Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
