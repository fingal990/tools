<?php

namespace App\Http\Requests\Admin;

use App\Models\ShippingZone;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShippingZoneRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限时直接 403，不显示表单错误。
     */
    public function authorize(): bool
    {
        $record = $this->route('shipping_zone');

        return $record instanceof ShippingZone
            ? (bool) $this->user('admin')?->can('update', $record)
            : (bool) $this->user('admin')?->can('create', ShippingZone::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $money = ['numeric', 'min:0', 'max:1000000', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_rest_of_world' => ['boolean'],
            'countries' => ['exclude_if:is_rest_of_world,1', 'required', 'array'],
            'countries.*' => ['string', Rule::in(array_keys(config('countries')))],
            'methods' => ['array', 'max:50'],
            'methods.*.id' => ['nullable', 'integer'],
            'methods.*.name' => ['required', 'string', 'max:255'],
            'methods.*.description' => ['nullable', 'string', 'max:255'],
            'methods.*.is_active' => ['boolean'],
            'methods.*.base_price' => ['required', ...$money],
            'methods.*.price_per_kg' => ['required', ...$money],
            'methods.*.free_over' => ['nullable', ...$money],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'countries.required' => '请选择这个区域包含的国家/地区，或打开"覆盖其他所有国家/地区"。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '区域名称',
            'sort_order' => '匹配优先级',
            'countries' => '国家/地区',
            'methods.*.name' => '方式名称',
            'methods.*.description' => '预计时效',
            'methods.*.base_price' => '基础运费',
            'methods.*.price_per_kg' => '每公斤加收',
            'methods.*.free_over' => '满额免邮门槛',
            'is_rest_of_world' => '覆盖其他所有国家/地区',
        ];
    }

    /**
     * @return array{name: string, sort_order: int, is_rest_of_world: bool, countries: list<string>}
     */
    public function zoneData(): array
    {
        $restOfWorld = $this->boolean('is_rest_of_world');

        return [
            'name' => (string) $this->input('name'),
            'sort_order' => (int) $this->input('sort_order', 0),
            'is_rest_of_world' => $restOfWorld,
            'countries' => $restOfWorld ? [] : array_values(array_unique((array) $this->input('countries', []))),
        ];
    }

    /**
     * 金额从元换成分。
     *
     * @return list<array<string, mixed>>
     */
    public function methodRows(): array
    {
        return collect($this->input('methods', []))->values()->map(fn (array $row) => [
            'id' => $row['id'] ?? null,
            'name' => (string) $row['name'],
            'description' => filled($row['description'] ?? null) ? (string) $row['description'] : null,
            'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'base_price' => (int) Money::toCents($row['base_price']),
            'price_per_kg' => (int) Money::toCents($row['price_per_kg']),
            'free_over' => Money::toCents($row['free_over'] ?? null),
        ])->all();
    }
}
