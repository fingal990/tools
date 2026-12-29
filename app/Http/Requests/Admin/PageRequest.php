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
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_description_zh' => ['nullable', 'string', 'max:500'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(Page::class)->ignore($page instanceof Page ? $page->id : null)],
            'is_published' => ['boolean'],
            'show_in_footer' => ['boolean'],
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
            'slug' => 'URL 别名',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pageData(): array
    {
        $data = $this->safe()->only(['title', 'title_zh', 'content', 'content_zh', 'meta_description', 'meta_description_zh', 'slug']);

        return [
            ...array_map(fn ($value) => $value === '' ? null : $value, $data),
            'is_published' => $this->boolean('is_published'),
            'show_in_footer' => $this->boolean('show_in_footer'),
            'sort_order' => (int) $this->input('sort_order', 0),
        ];
    }
}
