<?php

namespace App\Http\Requests\Admin;

use App\Models\Page;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $page = $this->route('page');

        return $page instanceof Page
            ? (bool) $this->user('admin')?->can('update', $page)
            : (bool) $this->user('admin')?->can('create', Page::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $page = $this->route('page');

        return [
            'title' => ['required', 'string', 'max:255'],
            'title_zh' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:500000'],
            'content_zh' => ['nullable', 'string', 'max:500000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_title_zh' => ['nullable', 'string', 'max:255'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'meta_keywords_zh' => ['nullable', 'string', 'max:500'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_description_zh' => ['nullable', 'string', 'max:500'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(Page::class)->ignore($page instanceof Page ? $page->id : null)],
            'is_published' => ['boolean'],
            'show_in_footer' => ['boolean'],
            'footer_group' => ['nullable', Rule::in(array_keys(Page::FOOTER_GROUPS))],
            'show_in_header' => ['boolean'],
            'template' => ['nullable', Rule::in(array_keys(Page::TEMPLATES))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => '英文标题',
            'title_zh' => '中文标题',
            'content' => '英文内容',
            'content_zh' => '中文内容',
            'slug' => '网址名称',
            'footer_group' => '页脚分栏',
            'template' => '页面模板',
            'is_published' => '发布',
            'show_in_header' => '在顶部导航显示',
            'show_in_footer' => '在页脚显示链接',
            'sort_order' => '排序',
        ];
    }

    private function current(string $field, mixed $default): mixed
    {
        $page = $this->route('page');

        return $page instanceof Page ? $page->getAttribute($field) : $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function pageData(): array
    {
        $data = $this->safe()->only(['title', 'title_zh', 'content', 'content_zh', 'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh', 'slug']);

        return [
            ...array_map(fn ($value) => $value === '' ? null : $value, $data),
            'is_published' => $this->boolean('is_published'),
            'show_in_footer' => $this->boolean('show_in_footer'),
            // 没提交时保持原来的值（新页面用默认值）
            'footer_group' => (string) ($this->input('footer_group') ?: $this->current('footer_group', 'service')),
            'show_in_header' => $this->has('show_in_header') ? $this->boolean('show_in_header') : (bool) $this->current('show_in_header', false),
            'template' => (string) ($this->input('template') ?: $this->current('template', 'default')),
            'sort_order' => (int) $this->input('sort_order', 0),
        ];
    }
}
