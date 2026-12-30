<?php

namespace App\Http\Requests;

use App\Models\ContactMessage;
use App\Models\Product;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * 留言和询盘表单：联系我们页面、商品页「Send Inquiry」、悬浮客服的邮件询盘（source 区分）。
 *
 * 防垃圾：隐藏的陷阱字段 website 必须为空；_t 是打开页面时加密的时间戳，
 * 不到 MIN_SECONDS 秒就提交（或时间戳无效）视为机器人。
 */
class ContactRequest extends FormRequest
{
    public const MIN_SECONDS = 3;

    public const MAX_ATTACHMENTS = 3;

    public const MAX_ATTACHMENT_KB = 5 * 1024;

    public const ATTACHMENT_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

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
            'source' => ['nullable', Rule::in(array_keys(ContactMessage::SOURCES))],
            'product_id' => ['nullable', 'integer', Rule::exists(Product::class, 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', Rule::in(array_keys(config('countries')))],
            'order_number' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            // 商品询盘才有的需求字段和附件
            'quantity' => ['exclude_unless:source,product', 'nullable', 'string', 'max:60'],
            'screen_size' => ['exclude_unless:source,product', 'nullable', 'string', 'max:100'],
            'application' => ['exclude_unless:source,product', 'nullable', 'string', Rule::in(ContactMessage::APPLICATIONS)],
            'expected_lead_time' => ['exclude_unless:source,product', 'nullable', 'string', 'max:100'],
            'attachments' => ['exclude_unless:source,product', 'nullable', 'array', 'max:'.self::MAX_ATTACHMENTS],
            'attachments.*' => ['exclude_unless:source,product', 'file', File::types(self::ATTACHMENT_TYPES)->max(self::MAX_ATTACHMENT_KB)],
            '_form' => ['nullable', Rule::in(['inline', 'modal'])],
        ];
    }

    /**
     * 商品询盘和悬浮客服的邮件表单用自己的错误包，错误只显示在各自的表单里
     * （商品页上还有加入购物车表单）。
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = match ($this->source()) {
            ContactMessage::SOURCE_WIDGET => 'widget',
            ContactMessage::SOURCE_PRODUCT => 'inquiry',
            default => 'default',
        };
    }

    public function source(): string
    {
        $source = (string) $this->input('source');

        return array_key_exists($source, ContactMessage::SOURCES) ? $source : ContactMessage::SOURCE_CONTACT;
    }

    /**
     * 提交后回到页面上表单所在的位置。
     */
    public function anchor(): string
    {
        return match ($this->source()) {
            // 弹窗里的表单：回到页面后重新打开弹窗，不用跳到页面底部
            ContactMessage::SOURCE_PRODUCT => $this->formName() === 'modal' ? '' : '#product-inquiry',
            ContactMessage::SOURCE_WIDGET => '',
            default => '#contact-form',
        };
    }

    /**
     * 商品页有两个询盘表单：页面底部（inline）和「Inquiry Now」弹窗（modal）。
     */
    public function formName(): string
    {
        return $this->input('_form') === 'modal' ? 'modal' : 'inline';
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'attachments.max' => __('You can attach at most :max files.'),
            'attachments.*.max' => __('Each file can be at most 5 MB.'),
            'attachments.*.mimes' => __('Attach PDF, JPG or PNG files only.'),
            'attachments.*.uploaded' => __('A file could not be uploaded. Each file can be at most 5 MB.'),
            'attachments.*.file' => __('A file could not be uploaded. Each file can be at most 5 MB.'),
            'application.in' => __('Please choose an application from the list.'),
            'country.in' => __('Please choose a country from the list.'),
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
            'company' => __('Company'),
            'phone' => __('WhatsApp / phone'),
            'country' => __('Country / region'),
            'order_number' => __('Order number (optional)'),
            'message' => __('Message'),
            'quantity' => __('Quantity'),
            'screen_size' => __('Screen size'),
            'application' => __('Application'),
            'expected_lead_time' => __('Expected delivery'),
            'attachments' => __('Attachments'),
            'attachments.*' => __('Attachment'),
        ];
    }

    /**
     * 校验失败时回到表单位置。
     */
    protected function getRedirectUrl(): string
    {
        return url()->previous().$this->anchor();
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
