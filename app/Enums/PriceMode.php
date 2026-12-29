<?php

namespace App\Enums;

/**
 * 报价配套清单的计价方式。
 */
enum PriceMode: string
{
    /** 含在箱体价格里：报价单显示 0.00 和「included in display price」 */
    case Included = 'included';
    /** 单独收费：按关联配件商品的价格（含阶梯价） */
    case Charged = 'charged';
    /** 选配：不计价，客户按需另购 */
    case Optional = 'optional';

    public function label(): string
    {
        return match ($this) {
            self::Included => '含在箱体价格里',
            self::Charged => '按配件商品价格收费',
            self::Optional => '选配（不计价）',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $m) => [$m->value => $m->label()])->all();
    }
}
