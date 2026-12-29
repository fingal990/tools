<?php

namespace App\Enums;

/**
 * 报价单状态：顾客生成 → 提交询盘 → 后台跟进（已联系 / 已成交 / 已关闭）。
 */
enum QuoteStatus: string
{
    case Generated = 'generated';
    case Submitted = 'submitted';
    case Contacted = 'contacted';
    case Won = 'won';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Generated => '已生成（未提交询盘）',
            self::Submitted => '新询盘',
            self::Contacted => '已联系',
            self::Won => '已成交',
            self::Closed => '已关闭',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Generated => '已生成',
            self::Submitted => '新询盘',
            self::Contacted => '已联系',
            self::Won => '已成交',
            self::Closed => '已关闭',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Generated => 'gray',
            self::Submitted => 'warning',
            self::Contacted => 'primary',
            self::Won => 'success',
            self::Closed => 'gray',
        };
    }

    /**
     * Statuses an admin can set (a quote becomes "submitted" when the customer sends it).
     *
     * @return list<self>
     */
    public static function adminChoices(): array
    {
        return [self::Submitted, self::Contacted, self::Won, self::Closed];
    }
}
