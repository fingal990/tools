<?php

namespace App\Http\Requests\Admin;

use App\Models\Brand;
use App\Rules\MediaPath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BrandRequest extends FormRequest
{
    public function authorize(): bool
    {
        $brand = $this->route('brand');

        return $brand instanceof Brand
            ? (bool) $this->user('admin')?->can('update', $brand)
            : (bool) $this->user('admin')?->can('create', Brand::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $brand = $this->route('brand');

        return [
            'name' => ['required', 'string', 'max:255'],
            'name_zh' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique(Brand::class)->ignore($brand instanceof Brand ? $brand->id : null)],
            'logo' => ['nullable', 'string', new MediaPath],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => '英文名称', 'name_zh' => '中文名称', 'slug' => '网址名称', 'logo' => '品牌 Logo',
            'is_active' => '在前台显示',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function brandData(): array
    {
        return [
            'name' => (string) $this->input('name'),
            'name_zh' => $this->input('name_zh') ?: null,
            'slug' => $this->input('slug') ?: null,
            'logo' => $this->input('logo') ?: null,
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
