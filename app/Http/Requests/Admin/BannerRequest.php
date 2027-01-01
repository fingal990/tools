<?php

namespace App\Http\Requests\Admin;

use App\Models\Banner;
use App\Rules\MediaPath;
use Illuminate\Foundation\Http\FormRequest;

class BannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $banner = $this->route('banner');

        return $banner instanceof Banner
            ? (bool) $this->user('admin')?->can('update', $banner)
            : (bool) $this->user('admin')?->can('create', Banner::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'title_zh' => ['nullable', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'subtitle_zh' => ['nullable', 'string', 'max:500'],
            'button_text' => ['nullable', 'string', 'max:60'],
            'button_text_zh' => ['nullable', 'string', 'max:60'],
            // 站内路径（/quote）或 http(s) 网址；不接受 javascript: 等
            'link' => ['nullable', 'string', 'max:500', 'regex:/^(\/(?!\/)|https?:\/\/)/i'],
            'image' => ['required', 'string', new MediaPath],
            'mobile_image' => ['nullable', 'string', new MediaPath],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['link.regex' => '链接请填写站内路径（以 / 开头，例如 /quote）或以 http:// / https:// 开头的网址。'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => '标题（英文）', 'subtitle' => '副标题（英文）', 'button_text' => '按钮文字（英文）', 'link' => '链接',
            'image' => '电脑端图片', 'mobile_image' => '手机端图片', 'image_alt' => '图片说明（Alt）', 'sort_order' => '排序',
            'starts_at' => '开始时间', 'ends_at' => '结束时间',
            'title_zh' => '标题（中文）',
            'subtitle_zh' => '副标题（中文）',
            'button_text_zh' => '按钮文字（中文）',
            'is_active' => '启用',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function bannerData(): array
    {
        $text = fn (string $key) => filled($this->input($key)) ? trim((string) $this->input($key)) : null;

        return [
            'title' => trim((string) $this->input('title')),
            'title_zh' => $text('title_zh'),
            'subtitle' => $text('subtitle'),
            'subtitle_zh' => $text('subtitle_zh'),
            'button_text' => $text('button_text'),
            'button_text_zh' => $text('button_text_zh'),
            'link' => $text('link'),
            'image' => (string) $this->input('image'),
            'mobile_image' => $text('mobile_image'),
            'image_alt' => $text('image_alt'),
            'sort_order' => (int) $this->input('sort_order', 0),
            'is_active' => $this->boolean('is_active'),
            'starts_at' => $this->date('starts_at'),
            'ends_at' => $this->date('ends_at'),
        ];
    }
}
