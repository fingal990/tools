<?php

namespace App\Http\Requests\Admin;

use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use App\Services\Catalog\ProductTemplateSwitcher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 参数模板表单：名称、两个开关和参数行 fields[序号][字段]（下拉选项 options 每行一个）。
 * 修改正在使用的模板会清除商品数据时（关掉开关、删除参数、删掉选项、改类型），要勾选 confirm_clear 才保存。
 */
class SpecTemplateRequest extends FormRequest
{
    public const MAX_FIELDS = 60;

    /** @var list<string>|null */
    private ?array $impactLines = null;

    public function authorize(): bool
    {
        $template = $this->template();

        return $template
            ? (bool) $this->user('admin')?->can('update', $template)
            : (bool) $this->user('admin')?->can('create', SpecTemplate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique(SpecTemplate::class)->ignore($this->template()?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'uses_led_specs' => ['boolean'],
            'uses_quote_components' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'confirm_clear' => ['boolean'],
            'fields' => ['array', 'max:'.self::MAX_FIELDS],
            'fields.*.id' => ['nullable', 'integer'],
            'fields.*.group' => ['nullable', 'string', 'max:60'],
            'fields.*.label' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'fields.*.label_zh' => ['nullable', 'string', 'max:100'],
            'fields.*.type' => ['required', Rule::in(array_keys(SpecTemplateField::TYPES))],
            'fields.*.unit' => ['nullable', 'string', 'max:20'],
            'fields.*.options' => ['nullable', 'string', 'max:5000'],
            'fields.*.placeholder' => ['nullable', 'string', 'max:150'],
            'fields.*.show_in_compare' => ['boolean'],
            'fields.*.is_filterable' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_values((array) $this->input('fields', [])) as $index => $row) {
                if (($row['type'] ?? null) !== 'select') {
                    continue;
                }

                $options = self::parseOptions((string) ($row['options'] ?? ''));

                if ($options === []) {
                    $validator->errors()->add("fields.{$index}.options", '下拉选项至少要有一个选项。');
                } elseif (count($options) > SpecTemplateField::MAX_OPTIONS) {
                    $validator->errors()->add("fields.{$index}.options", '下拉选项最多 '.SpecTemplateField::MAX_OPTIONS.' 个。');
                } elseif (collect($options)->contains(fn (string $o) => mb_strlen($o) > 100)) {
                    $validator->errors()->add("fields.{$index}.options", '每个选项最多 100 个字。');
                }
            }

            if ($validator->errors()->isNotEmpty() || $this->boolean('confirm_clear')) {
                return;
            }

            if ($this->impactLines() !== []) {
                $validator->errors()->add('confirm_clear', '这次修改会清除商品已填写的数据：'.implode('、', $this->impactLines()).'。确认没问题后勾选下面的「确认清除」再保存。');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '模板名称',
            'description' => '说明',
            'sort_order' => '排序',
            'fields.*.group' => '分组',
            'fields.*.label' => '参数名称（英文）',
            'fields.*.label_zh' => '参数名称（中文）',
            'fields.*.type' => '类型',
            'fields.*.unit' => '单位',
            'fields.*.options' => '下拉选项',
            'fields.*.placeholder' => '填写提示',
            'uses_led_specs' => 'LED 核心参数',
            'uses_quote_components' => '报价配套',
        ];
    }

    public function template(): ?SpecTemplate
    {
        $template = $this->route('spec_template');

        return $template instanceof SpecTemplate ? $template : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $text = fn (string $key) => filled($this->input($key)) ? trim((string) $this->input($key)) : null;
        $current = $this->template();

        return [
            'name' => trim((string) $this->input('name')),
            'description' => $text('description'),
            'uses_led_specs' => $this->boolean('uses_led_specs'),
            'uses_quote_components' => $this->boolean('uses_quote_components'),
            'sort_order' => $this->filled('sort_order')
                ? (int) $this->input('sort_order')
                : ($current?->sort_order ?? ((int) SpecTemplate::query()->max('sort_order') + 1)),
        ];
    }

    /**
     * 参数行。只有下拉能作为筛选条件；不是下拉时清空选项。
     *
     * @return list<array<string, mixed>>
     */
    public function fieldRows(): array
    {
        $text = fn (array $row, string $key) => filled($row[$key] ?? null) ? trim((string) $row[$key]) : null;

        return collect($this->input('fields', []))->values()->map(function (array $row) use ($text): array {
            $select = ($row['type'] ?? null) === 'select';

            return [
                'id' => $row['id'] ?? null,
                'group' => $text($row, 'group'),
                'label' => trim((string) $row['label']),
                'label_zh' => $text($row, 'label_zh'),
                'type' => (string) $row['type'],
                'unit' => ($row['type'] ?? null) === 'number' ? $text($row, 'unit') : null,
                'options' => $select ? self::parseOptions((string) ($row['options'] ?? '')) : null,
                'placeholder' => $text($row, 'placeholder'),
                'show_in_compare' => filter_var($row['show_in_compare'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'is_filterable' => $select && filter_var($row['is_filterable'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        })->all();
    }

    /**
     * 保存后会清除哪些商品数据（只有编辑正在使用的模板时才有）。
     *
     * @return list<string>
     */
    public function impactLines(): array
    {
        if ($this->impactLines !== null) {
            return $this->impactLines;
        }

        $template = $this->template();
        $productIds = $template ? $template->products()->pluck('id')->map(fn ($id) => (int) $id)->all() : [];

        if ($productIds === []) {
            return $this->impactLines = [];
        }

        $impact = app(ProductTemplateSwitcher::class)->impact(
            $productIds,
            $this->boolean('uses_led_specs'),
            $this->boolean('uses_quote_components'),
            $this->pendingFields($template),
        );

        return $this->impactLines = ProductTemplateSwitcher::describe($impact);
    }

    /**
     * 提交的参数（还没保存）。只有本模板已有的 id 才算保留的参数。
     *
     * @return Collection<int, SpecTemplateField>
     */
    private function pendingFields(SpecTemplate $template): Collection
    {
        $own = $template->fields()->pluck('id')->map(fn ($id) => (int) $id)->all();

        return collect($this->fieldRows())->map(function (array $row) use ($own): SpecTemplateField {
            $field = new SpecTemplateField(collect($row)->except('id')->all());
            $id = filled($row['id']) ? (int) $row['id'] : null;
            $field->id = $id !== null && in_array($id, $own, true) ? $id : null;

            return $field;
        });
    }

    /**
     * 「每行一个」的选项：去掉空行和重复。
     *
     * @return list<string>
     */
    public static function parseOptions(string $text): array
    {
        $options = array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []);

        return array_values(array_unique(array_filter($options, fn (string $o) => $o !== '')));
    }
}
