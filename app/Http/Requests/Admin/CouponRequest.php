<?php

namespace App\Http\Requests\Admin;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CouponRequest extends FormRequest
{
    /**
     * 权限在校验之前检查：没有权限时直接 403，不显示表单错误。
     */
    public function authorize(): bool
    {
        $record = $this->route('coupon');

        return $record instanceof Coupon
            ? (bool) $this->user('admin')?->can('update', $record)
            : (bool) $this->user('admin')?->can('create', Coupon::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');
        $money = ['numeric', 'min:0', 'max:1000000', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'is_automatic' => ['boolean'],
            'code' => ['exclude_if:is_automatic,1', 'required', 'string', 'max:50', 'alpha_dash:ascii', Rule::unique(Coupon::class, 'code')->ignore($coupon?->id)],
            'is_active' => ['boolean'],
            'type' => ['required', Rule::enum(CouponType::class)],
            'percent_value' => ['exclude_unless:type,'.CouponType::Percent->value, 'required', 'integer', 'min:1', 'max:100'],
            'fixed_value' => ['exclude_unless:type,'.CouponType::Fixed->value, 'required', ...$money, 'gt:0'],
            'min_subtotal' => ['nullable', ...$money],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', Rule::when($this->filled('starts_at'), 'after:starts_at')],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'once_per_customer' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '活动名称',
            'code' => '优惠码',
            'type' => '优惠类型',
            'percent_value' => '折扣比例',
            'fixed_value' => '立减金额',
            'min_subtotal' => '最低消费门槛',
            'starts_at' => '开始时间',
            'ends_at' => '结束时间',
            'usage_limit' => '使用次数上限',
            'is_automatic' => '自动生效',
            'once_per_customer' => '每位顾客限用一次',
            'is_active' => '启用活动',
        ];
    }

    /**
     * 表单字段 → 数据库列：百分比或立减金额合并到 value（金额是分，免运费为 0）；自动满减没有优惠码。
     *
     * @return array<string, mixed>
     */
    public function couponData(): array
    {
        $type = CouponType::from((string) $this->input('type'));
        $automatic = $this->boolean('is_automatic');

        return [
            'name' => (string) $this->input('name'),
            'is_automatic' => $automatic,
            'code' => $automatic ? null : (string) $this->input('code'),
            'is_active' => $this->boolean('is_active'),
            'type' => $type,
            'value' => match ($type) {
                CouponType::Percent => (int) $this->input('percent_value'),
                CouponType::Fixed => (int) Money::toCents($this->input('fixed_value')),
                CouponType::FreeShipping => 0,
            },
            'min_subtotal' => Money::toCents($this->input('min_subtotal')),
            'starts_at' => $this->date('starts_at'),
            'ends_at' => $this->date('ends_at'),
            'usage_limit' => $this->filled('usage_limit') ? (int) $this->input('usage_limit') : null,
            'once_per_customer' => $this->boolean('once_per_customer'),
        ];
    }
}
