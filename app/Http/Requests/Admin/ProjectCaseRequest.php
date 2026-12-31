<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Models\ProjectCase;
use App\Rules\MediaPath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->projectCase();

        return $case
            ? (bool) $this->user('admin')?->can('update', $case)
            : (bool) $this->user('admin')?->can('create', ProjectCase::class);
    }

    protected function prepareForValidation(): void
    {
        // 图片选择器全部移除时会提交一个空值
        $this->merge([
            'images' => array_values(array_filter((array) $this->input('images', []), fn ($path) => is_string($path) && $path !== '')),
            'product_ids' => array_values(array_filter((array) $this->input('product_ids', []), fn ($id) => $id !== null && $id !== '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $case = $this->projectCase();
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];

        return [
            'title' => ['required', 'string', 'max:255'],
            'title_zh' => $text(255),
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(ProjectCase::class)->ignore($case?->id)],
            'location' => $text(150),
            'country' => ['nullable', 'string', Rule::in(array_keys(config('countries')))],
            'year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'application' => $text(60),
            'screen_spec' => $text(255),
            'cover' => ['nullable', 'string', new MediaPath],
            'images' => ['array', 'max:'.ProjectCase::MAX_IMAGES],
            'images.*' => ['string', new MediaPath],
            'image_alts' => ['nullable', 'array'],
            'image_alts.*' => ['nullable', 'string', 'max:255'],
            'summary' => $text(1000),
            'summary_zh' => $text(1000),
            'content' => $text(500000),
            'content_zh' => $text(500000),
            'meta_title' => $text(255),
            'meta_title_zh' => $text(255),
            'meta_keywords' => $text(500),
            'meta_keywords_zh' => $text(500),
            'meta_description' => $text(500),
            'meta_description_zh' => $text(500),
            'product_ids' => ['array', 'max:'.ProjectCase::MAX_PRODUCTS],
            'product_ids.*' => ['integer', 'distinct', Rule::exists(Product::class, 'id')],
            'is_featured' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => '英文标题', 'title_zh' => '中文标题', 'slug' => '网址名称', 'location' => '项目地点', 'country' => '国家/地区',
            'year' => '年份', 'application' => '应用场景', 'screen_spec' => '屏幕规格', 'cover' => '封面图', 'images' => '项目图集',
            'images.*' => '项目图集', 'summary' => '英文摘要', 'content' => '英文正文', 'product_ids' => '相关商品', 'sort_order' => '排序',
            'summary_zh' => '中文摘要',
            'content_zh' => '中文正文',
            'image_alts' => '图片说明（Alt 文字）',
            'is_active' => '在前台显示',
            'is_featured' => '首页推荐',
        ];
    }

    public function projectCase(): ?ProjectCase
    {
        $case = $this->route('project_case');

        return $case instanceof ProjectCase ? $case : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function caseData(): array
    {
        $fields = [
            'title', 'title_zh', 'slug', 'location', 'country', 'application', 'screen_spec', 'cover',
            'summary', 'summary_zh', 'content', 'content_zh',
            'meta_title', 'meta_title_zh', 'meta_keywords', 'meta_keywords_zh', 'meta_description', 'meta_description_zh',
        ];
        $data = [];

        foreach ($fields as $field) {
            $value = $this->input($field);
            $data[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        $images = $this->input('images', []);
        // Alt 文字和图片一一对应（图片选择器按显示顺序提交）
        $alts = array_values((array) $this->input('image_alts', []));

        return [
            ...$data,
            'title' => trim((string) $this->input('title')),
            'year' => $this->filled('year') ? (int) $this->input('year') : null,
            'images' => $images,
            'image_alts' => array_map(fn ($i) => filled($alts[$i] ?? null) ? trim((string) $alts[$i]) : null, array_keys($images)) ?: null,
            'is_featured' => $this->boolean('is_featured'),
            'is_active' => $this->boolean('is_active'),
            'sort_order' => (int) $this->input('sort_order', 0),
        ];
    }

    /**
     * @return array<int, array{sort_order: int}>
     */
    public function productSync(): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) $this->input('product_ids', []))));

        return collect($ids)->mapWithKeys(fn (int $id, int $index) => [$id => ['sort_order' => $index]])->all();
    }
}
