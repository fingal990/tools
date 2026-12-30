<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Database\Factories\SpecTemplateFieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/**
 * 参数模板里的一个参数。label 是前台显示的英文名（label_zh 中文前台用），type：text 文本、number 数字（可带单位）、
 * select 下拉（options 是可选值列表，前台显示原值）。show_in_compare：在对比页显示；is_filterable：分类页按它筛选（只有下拉）。
 */
#[Fillable(['group', 'label', 'label_zh', 'type', 'unit', 'options', 'placeholder', 'show_in_compare', 'is_filterable', 'sort_order'])]
class SpecTemplateField extends Model
{
    /** @use HasFactory<SpecTemplateFieldFactory> */
    use HasFactory, HasLocalizedFields;

    public const TYPES = ['text' => '文本', 'number' => '数字', 'select' => '下拉选项'];

    public const MAX_OPTIONS = 50;

    /**
     * @return BelongsTo<SpecTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SpecTemplate::class, 'spec_template_id');
    }

    /**
     * @return HasMany<ProductSpecValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(ProductSpecValue::class);
    }

    public function isSelect(): bool
    {
        return $this->type === 'select';
    }

    public function isNumber(): bool
    {
        return $this->type === 'number';
    }

    /**
     * @return list<string>
     */
    public function optionList(): array
    {
        return array_values(array_filter(array_map('strval', (array) ($this->options ?? [])), fn (string $v) => $v !== ''));
    }

    /**
     * 前台显示的值：数字去掉多余的 0 并加单位。
     */
    public function display(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        if ($this->isNumber() && is_numeric($value)) {
            $value = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
        }

        return $this->unit ? "{$value} {$this->unit}" : $value;
    }

    /**
     * 已保存的值在这个参数的类型和选项下还有效（改了类型或删了选项后，无效的值会被清除）。
     */
    public function accepts(string $value): bool
    {
        return match ($this->type) {
            'number' => is_numeric($value),
            'select' => in_array($value, $this->optionList(), true),
            default => true,
        };
    }

    /**
     * 校验规则：数字按数字校验，下拉值必须是选项之一。
     *
     * @return list<mixed>
     */
    public function rules(): array
    {
        return match ($this->type) {
            'number' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000'],
            'select' => ['nullable', 'string', Rule::in($this->optionList())],
            default => ['nullable', 'string', 'max:255'],
        };
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'show_in_compare' => 'boolean',
            'is_filterable' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
