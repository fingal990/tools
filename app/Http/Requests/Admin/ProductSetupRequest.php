<?php

namespace App\Http\Requests\Admin;

use App\Models\SpecTemplate;
use App\Support\Admin\ProductSetup;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 新建商品向导的一步：区块由步骤决定（不看表单里的 _sections）。第一步必须选模板；
 * 最后一步用「上架 / 暂不上架」按钮（publish=1/0）决定 is_active，上架时价格要大于 0。
 */
class ProductSetupRequest extends ProductRequest
{
    public function step(): int
    {
        $step = $this->route('step');

        return is_numeric($step) ? (int) $step : ProductSetup::FIRST;
    }

    public function sections(): array
    {
        return ProductSetup::sections($this->step());
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->step() === ProductSetup::LAST && $this->has('publish')) {
            $this->merge(['is_active' => $this->boolean('publish') ? '1' : '0']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        if ($this->step() === ProductSetup::FIRST) {
            $rules['spec_template_id'] = ['required', 'integer', Rule::exists(SpecTemplate::class, 'id')];
        }

        $rules['_go'] = ['nullable', 'string', 'max:10'];

        return $rules;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            $product = $this->product();

            if ($this->step() === ProductSetup::LAST && $this->boolean('is_active') && $product && $product->price <= 0) {
                $validator->errors()->add('is_active', '销售价格还是 0，请先在「价格与库存」填写价格再上架。');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'spec_template_id.required' => '请选择商品类型（参数模板）。'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'spec_template_id' => '商品类型（参数模板）'];
    }

    /**
     * 第一步选择的模板（已有商品换模板时用）。
     */
    public function chosenTemplate(): ?SpecTemplate
    {
        return $this->step() === ProductSetup::FIRST && $this->filled('spec_template_id')
            ? SpecTemplate::query()->find((int) $this->input('spec_template_id'))
            : null;
    }
}
