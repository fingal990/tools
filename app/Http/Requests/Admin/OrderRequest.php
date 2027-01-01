<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Models\Quote;
use App\Services\Checkout\CheckoutService;
use App\Services\Orders\AdminOrderData;
use App\Services\Orders\AdminOrderLine;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * 后台开单的表单（新建、从报价单生成、修改）。金额按元填写，这里换成分；小计、总额由 AdminOrderData 重新计算，
 * 浏览器算的合计不用。库存在 OrderFactory 里加锁后检查。
 */
class OrderRequest extends FormRequest
{
    /**
     * 一张订单最多的行数。
     */
    public const MAX_LINES = 200;

    /**
     * order_items 的金额列是 unsigned int（分）。
     */
    private const MAX_LINE_TOTAL = 4_294_967_295;

    /**
     * 权限在校验之前检查：新建要「后台开单」（从报价单生成还要能查看报价单）；修改还要订单没收过钱。
     */
    public function authorize(): bool
    {
        $admin = $this->user('admin');
        $order = $this->route('order');

        if ($order instanceof Order) {
            return (bool) $admin?->can('update', $order);
        }

        return (bool) $admin?->can('create', Order::class)
            && (! $this->filled('quote_id') || $admin->can('viewAny', Quote::class));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $money = fn (string $max) => ['nullable', 'numeric', 'min:0', 'max:'.$max, 'decimal:0,2'];

        return [
            'quote_id' => $this->route('order') instanceof Order ? ['prohibited'] : ['nullable', 'integer', Rule::exists('quotes', 'id')],
            'customer.email' => ['required', 'string', 'email', 'max:255'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.company' => ['nullable', 'string', 'max:255'],
            'customer.phone' => ['nullable', 'string', 'max:32'],
            'address.first_name' => ['required', 'string', 'max:100'],
            'address.last_name' => ['nullable', 'string', 'max:100'],
            'address.company' => ['nullable', 'string', 'max:255'],
            'address.line1' => ['nullable', 'string', 'max:255'],
            'address.line2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['nullable', 'string', 'max:100'],
            'address.state' => ['nullable', 'string', 'max:100'],
            'address.postal_code' => ['nullable', 'string', 'max:20'],
            'address.country_code' => ['required', Rule::in(array_keys(config('countries')))],
            'address.phone' => ['nullable', 'string', 'max:32'],
            'items' => ['required', 'array', 'max:'.self::MAX_LINES],
            'items.*' => ['array'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_variant_id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.sku' => ['nullable', 'string', 'max:255'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
            'shipping_method_name' => ['required', 'string', 'max:255'],
            'shipping_total' => $money('9999999.99'),
            'discount_total' => $money('9999999.99'),
            'tax_total' => $money('9999999.99'),
            'deposit_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'deposit_amount' => $money('99999999.99'),
            'payment_terms' => ['nullable', 'string', 'max:2000'],
            'notify_customer' => ['boolean'],
        ];
    }

    /**
     * 合计检查（用服务器算出的金额）：总额大于 0、折扣不超过商品小计、订金不超过总额、每行金额放得下。
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $this->orderData();

            foreach ($data->lines as $i => $line) {
                if ($line->lineTotal() > self::MAX_LINE_TOTAL) {
                    $validator->errors()->add("items.{$i}.quantity", '这一行的金额太大了，请拆成几行。');
                }
            }

            if ($data->discount > $data->subtotal()) {
                $validator->errors()->add('discount_total', '折扣不能超过商品小计 '.Money::format($data->subtotal()).'。');
            } elseif ($data->total() <= 0) {
                $validator->errors()->add('items', '订单总额要大于 0。');
            } elseif ($data->deposit !== null && $data->deposit > $data->total()) {
                $validator->errors()->add('deposit_amount', '订金不能超过订单总额 '.Money::format($data->total()).'。');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => '请至少添加一行商品。',
            'items.max' => '一张订单最多 '.self::MAX_LINES.' 行。',
            'quote_id.prohibited' => '修改订单时不能换报价单。',
            'address.country_code.in' => '请选择收货国家/地区。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'quote_id' => '报价单',
            'customer.email' => '客户邮箱',
            'customer.name' => '客户姓名',
            'customer.company' => '客户公司',
            'customer.phone' => '客户电话',
            'address.first_name' => '收货人名字',
            'address.last_name' => '收货人姓氏',
            'address.company' => '收货公司',
            'address.line1' => '地址',
            'address.line2' => '地址第二行',
            'address.city' => '城市',
            'address.state' => '州/省',
            'address.postal_code' => '邮编',
            'address.country_code' => '国家/地区',
            'address.phone' => '收货电话',
            'items' => '商品明细',
            'items.*' => '商品行',
            'items.*.product_id' => '商品',
            'items.*.product_variant_id' => '规格',
            'items.*.name' => '商品名称',
            'items.*.sku' => 'SKU',
            'items.*.unit_price' => '单价',
            'items.*.quantity' => '数量',
            'items.*.note' => '行备注',
            'shipping_method_name' => '运输方式',
            'shipping_total' => '运费',
            'discount_total' => '折扣',
            'tax_total' => '税费',
            'deposit_percent' => '订金比例',
            'deposit_amount' => '订金金额',
            'payment_terms' => '付款条款',
            'notify_customer' => '发送订单邮件给客户',
        ];
    }

    /**
     * 校验过的表单换成分。订金金额没填时按比例算（四舍五入到分）。
     */
    public function orderData(): AdminOrderData
    {
        $text = fn (mixed $value): ?string => filled($value) ? trim((string) $value) : null;
        $cents = fn (string $key): int => (int) Money::toCents($this->input($key)) ?: 0;

        $lines = array_map(fn (array $line) => new AdminOrderLine(
            productId: filled($line['product_id'] ?? null) ? (int) $line['product_id'] : null,
            variantId: filled($line['product_variant_id'] ?? null) ? (int) $line['product_variant_id'] : null,
            name: trim((string) $line['name']),
            sku: $text($line['sku'] ?? null),
            unitPrice: (int) Money::toCents($line['unit_price']),
            quantity: (int) $line['quantity'],
            note: $text($line['note'] ?? null),
        ), array_values((array) $this->input('items', [])));

        $address = [];
        foreach (CheckoutService::ADDRESS_FIELDS as $field) {
            $address[$field] = $text($this->input("address.{$field}"));
        }

        $data = new AdminOrderData(
            email: trim((string) $this->input('customer.email')),
            customerName: trim((string) $this->input('customer.name')),
            company: $text($this->input('customer.company')),
            phone: $text($this->input('customer.phone')),
            address: $address,
            lines: $lines,
            shippingMethodName: trim((string) $this->input('shipping_method_name')),
            shipping: $cents('shipping_total'),
            discount: $cents('discount_total'),
            tax: $cents('tax_total'),
            deposit: null,
            paymentTerms: $text($this->input('payment_terms')),
            quoteId: filled($this->input('quote_id')) ? (int) $this->input('quote_id') : null,
        );

        $deposit = match (true) {
            filled($this->input('deposit_amount')) => $cents('deposit_amount'),
            filled($this->input('deposit_percent')) => (int) round($data->total() * (float) $this->input('deposit_percent') / 100),
            default => null,
        };

        return new AdminOrderData(...[...get_object_vars($data), 'deposit' => $deposit]);
    }
}
