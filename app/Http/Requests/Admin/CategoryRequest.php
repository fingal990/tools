<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use App\Rules\MediaPath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $category = $this->route('category');

        return $category instanceof Category
            ? (bool) $this->user('admin')?->can('update', $category)
            : (bool) $this->user('admin')?->can('create', Category::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $current = $category instanceof Category ? $category : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'name_zh' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(Category::class)->ignore($current?->id)],
            // 不能把分类移到它自己或它的子分类下面
            'parent_id' => ['nullable', 'integer', Rule::exists(Category::class, 'id'), Rule::notIn($current ? $current->descendantIds() : [])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
            'description_zh' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', new MediaPath],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_title_zh' => ['nullable', 'string', 'max:255'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'meta_keywords_zh' => ['nullable', 'string', 'max:500'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_description_zh' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['parent_id.not_in' => '不能把分类放到它自己或它的子分类下面。'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => '英文名称', 'name_zh' => '中文名称', 'slug' => 'URL 别名', 'parent_id' => '上级分类', 'sort_order' => '排序', 'image' => '分类配图'];
    }

    /**
     * @return array<string, mixed>
     */
    public function categoryData(): array
    {
        $data = $this->safe()->only([
            'name', 'name_zh', 'slug', 'parent_id', 'description', 'description_zh', 'image',
            'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh',
        ]);

        return [
            ...array_map(fn ($value) => $value === '' ? null : $value, $data),
            'name' => (string) $this->input('name'),
            'sort_order' => (int) $this->input('sort_order', 0),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
