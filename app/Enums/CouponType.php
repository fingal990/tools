<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CouponType: string implements HasLabel
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeShipping = 'free_shipping';

    public function getLabel(): string
    {
        if (app()->getLocale() === 'zh_CN') {
            return match ($this) {
                self::Percent => '百分比折扣',
                self::Fixed => '固定金额立减',
                self::FreeShipping => '免运费',
            };
        }

        return match ($this) {
            self::Percent => 'Percentage off',
            self::Fixed => 'Fixed amount off',
            self::FreeShipping => 'Free shipping',
        };
    }
}
