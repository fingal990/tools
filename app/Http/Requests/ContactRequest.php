<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;

/**
 * 联系我们页面的留言表单。
 *
 * 防垃圾：隐藏的陷阱字段 website 必须为空；_t 是打开页面时加密的时间戳，
 * 不到 MIN_SECONDS 秒就提交（或时间戳无效）视为机器人。
 */
class ContactRequest extends FormRequest
{
    public const MIN_SECONDS = 3;

    /**
     * 新表单的时间戳字段值。
     */
    public static function timestamp(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'order_number' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => __('Please fill in :attribute.'),
            'email' => __('Please enter a valid email address.'),
            'min' => __(':attribute must be at least :min characters.'),
            'max' => __(':attribute may not be longer than :max characters.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('Your name'),
            'email' => __('Email address'),
            'order_number' => __('Order number (optional)'),
            'message' => __('Message'),
        ];
    }

    /**
     * 校验失败时回到表单位置。
     */
    protected function getRedirectUrl(): string
    {
        return url()->previous().'#contact-form';
    }

    /**
     * 像机器人：陷阱字段有值，或者时间戳无效 / 提交得太快。
     */
    public function looksAutomated(): bool
    {
        if (filled($this->input('website'))) {
            return true;
        }

        try {
            $openedAt = (int) Crypt::decryptString((string) $this->input('_t'));
        } catch (DecryptException) {
            return true;
        }

        return now()->timestamp - $openedAt < self::MIN_SECONDS;
    }
}
