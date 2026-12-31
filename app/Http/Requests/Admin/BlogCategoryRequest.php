<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BlogCategoryRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限时直接 403，不显示表单错误。
     */
    public function authorize(): bool
    {
        $category = $this->route('blog_category');

        return $category instanceof BlogCategory
            ? (bool) $this->user('admin')?->can('update', $category)
            : (bool) $this->user('admin')?->can('create', BlogCategory::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('blog_category');

        return [
            'name' => ['required', 'string', 'max:255'],
            'name_zh' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(BlogCategory::class)->ignore($category instanceof BlogCategory ? $category->id : null)],
            'description' => ['nullable', 'string', 'max:1000'],
            'description_zh' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '英文名称',
            'name_zh' => '中文名称',
            'slug' => '网址名称',
            'description' => '英文说明',
            'description_zh' => '中文说明',
            'sort_order' => '排序',
            'is_active' => '在前台显示',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function categoryData(): array
    {
        return [
            'name' => trim((string) $this->input('name')),
            'name_zh' => $this->input('name_zh') ?: null,
            'slug' => $this->input('slug') ?: null,
            'description' => $this->input('description') ?: null,
            'description_zh' => $this->input('description_zh') ?: null,
            'is_active' => $this->boolean('is_active'),
            'sort_order' => (int) $this->input('sort_order', 0),
        ];
    }
}
