<?php

namespace App\Enums;

/**
 * 现货按库存数量销售、下单扣库存；按订单生产不限数量、不扣库存（LED 箱体常见）。
 */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case MadeToOrder = 'made_to_order';

    public function label(): string
    {
        return match ($this) {
            self::InStock => '现货（按库存销售）',
            self::MadeToOrder => '按订单生产（不限库存）',
        };
    }

    public function storefrontLabel(): string
    {
        return match ($this) {
            self::InStock => 'In stock',
            self::MadeToOrder => 'Made to order',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
