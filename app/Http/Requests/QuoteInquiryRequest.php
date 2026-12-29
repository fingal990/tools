<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * 报价单页面的询盘表单：顾客把报价单连同联系方式发给销售。防垃圾规则同联系我们表单。
 */
class QuoteInquiryRequest extends ContactRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', Rule::in(array_keys(config('countries')))],
            'message' => ['nullable', 'string', 'max:5000'],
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
            'message' => __('Message'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return url()->previous().'#quote-inquiry';
    }
}
