<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Product;
use App\Rules\MediaPath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class BlogPostRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限时直接 403，不显示表单错误。
     */
    public function authorize(): bool
    {
        $post = $this->route('blog_post');

        return $post instanceof BlogPost
            ? (bool) $this->user('admin')?->can('update', $post)
            : (bool) $this->user('admin')?->can('create', BlogPost::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $post = $this->route('blog_post');

        return [
            'title' => ['required', 'string', 'max:255'],
            'title_zh' => ['nullable', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'excerpt_zh' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:500000'],
            'content_zh' => ['nullable', 'string', 'max:500000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_title_zh' => ['nullable', 'string', 'max:255'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'meta_keywords_zh' => ['nullable', 'string', 'max:500'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_description_zh' => ['nullable', 'string', 'max:500'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(BlogPost::class)->ignore($post instanceof BlogPost ? $post->id : null)],
            'blog_category_id' => ['nullable', 'integer', Rule::exists(BlogCategory::class, 'id')],
            'cover_image' => ['nullable', 'string', new MediaPath],
            'is_published' => ['boolean'],
            'published_at' => ['nullable', 'date'],
            'product_ids' => ['nullable', 'array', 'max:'.BlogPost::MAX_PRODUCTS],
            'product_ids.*' => ['integer', 'distinct', Rule::exists(Product::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_ids.max' => '最多关联 '.BlogPost::MAX_PRODUCTS.' 个商品。',
            'product_ids.*.exists' => '选择的商品不存在，可能已被删除。',
        ];
    }

    /**
     * 关联商品：商品 ID => 排序（按提交顺序）。没有提交时表示清空。
     *
     * @return array<int, array{sort_order: int}>
     */
    public function productSync(): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) $this->input('product_ids', []))));

        return collect($ids)->mapWithKeys(fn (int $id, int $index) => [$id => ['sort_order' => $index]])->all();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => '英文标题',
            'title_zh' => '中文标题',
            'excerpt' => '英文摘要',
            'excerpt_zh' => '中文摘要',
            'content' => '英文正文',
            'content_zh' => '中文正文',
            'meta_description' => 'SEO 描述（英文）',
            'meta_description_zh' => 'SEO 描述（中文）',
            'slug' => 'URL 别名',
            'blog_category_id' => '分类',
            'cover_image' => '封面图',
            'product_ids' => '关联商品',
            'published_at' => '发布时间',
        ];
    }

    /**
     * 发布时间留空时由 BlogPost 模型在保存时填成当前时间。
     *
     * @return array<string, mixed>
     */
    public function postData(): array
    {
        $text = $this->safe()->only(['title', 'title_zh', 'excerpt', 'excerpt_zh', 'content', 'content_zh', 'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh', 'slug', 'cover_image']);

        return [
            ...array_map(fn ($value) => is_string($value) && trim($value) === '' ? null : $value, $text),
            'blog_category_id' => $this->filled('blog_category_id') ? (int) $this->input('blog_category_id') : null,
            'is_published' => $this->boolean('is_published'),
            'published_at' => $this->filled('published_at') ? Carbon::parse((string) $this->input('published_at')) : null,
        ];
    }
}
