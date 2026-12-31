<?php

namespace App\Http\Requests\Admin;

use App\Models\TaxRate;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxRateRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限时直接 403，不显示表单错误。
     */
    public function authorize(): bool
    {
        $record = $this->route('tax_rate');

        return $record instanceof TaxRate
            ? (bool) $this->user('admin')?->can('update', $record)
            : (bool) $this->user('admin')?->can('create', TaxRate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var TaxRate|null $rate */
        $rate = $this->route('tax_rate');
        $state = $this->filled('state') ? trim((string) $this->input('state')) : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'country_code' => [
                'required',
                Rule::in(array_keys(config('countries'))),
                // 同一个国家 + 州/省只能有一条税率（州/省为空表示全国统一）。
                Rule::unique(TaxRate::class, 'country_code')
                    ->where(fn (Builder $query) => $state === null ? $query->whereNull('state') : $query->where('state', $state))
                    ->ignore($rate?->id),
            ],
            'state' => ['nullable', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,3'],
            'applies_to_shipping' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'country_code.unique' => '该国家/地区与州省组合已存在税率配置。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '税种名称',
            'country_code' => '国家/地区',
            'state' => '州/省',
            'rate' => '税率',
            'applies_to_shipping' => '运费同步计税',
        ];
    }

    /**
     * @return array{name: string, country_code: string, state: string|null, rate: string, applies_to_shipping: bool}
     */
    public function taxRateData(): array
    {
        return [
            'name' => (string) $this->input('name'),
            'country_code' => (string) $this->input('country_code'),
            'state' => $this->filled('state') ? trim((string) $this->input('state')) : null,
            'rate' => (string) $this->input('rate'),
            'applies_to_shipping' => $this->boolean('applies_to_shipping'),
        ];
    }
}
