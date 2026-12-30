<?php

namespace App\Models;

use Database\Factories\SpecTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 参数模板（后台 商品目录 → 参数模板）。uses_led_specs：商品编辑页显示 LED 核心参数（点间距、箱体尺寸等
 * product_specs 的固定字段，报价器要用）；uses_quote_components：显示报价配套。fields 是模板自己的参数，
 * 商品填写的值存在 product_spec_values。分类和商品各自选用模板（spec_template_id）。
 */
#[Fillable(['key', 'name', 'description', 'uses_led_specs', 'uses_quote_components', 'sort_order'])]
class SpecTemplate extends Model
{
    /** @use HasFactory<SpecTemplateFactory> */
    use HasFactory;

    /** 预设模板的 key（迁移里创建）。 */
    public const LED_CABINET = 'led_cabinet';

    public const MODULE_ACCESSORY = 'module_accessory';

    public const OTHER = 'other';

    /**
     * @return HasMany<SpecTemplateField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(SpecTemplateField::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public static function preset(string $key): ?self
    {
        return static::query()->where('key', $key)->first();
    }

    /**
     * 下拉选项：id => 名称，按排序。
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        return static::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * 模板参数按分组：[分组名 => [参数, ...]]，没有分组的放在「其他参数」。
     *
     * @return array<string, list<SpecTemplateField>>
     */
    public function groupedFields(): array
    {
        $groups = [];

        foreach ($this->fields as $field) {
            $groups[$field->group ?: '其他参数'][] = $field;
        }

        return $groups;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'uses_led_specs' => 'boolean',
            'uses_quote_components' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
