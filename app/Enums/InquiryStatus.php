<?php

namespace App\Enums;

/**
 * 询盘（contact_messages）的跟进状态：新询盘 → 跟进中 → 已报价 → 成交；无效（垃圾、重复、找错人）。
 */
enum InquiryStatus: string
{
    case New = 'new';
    case Following = 'following';
    case Quoted = 'quoted';
    case Won = 'won';
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::New => '新询盘',
            self::Following => '跟进中',
            self::Quoted => '已报价',
            self::Won => '成交',
            self::Invalid => '无效',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Following => 'primary',
            self::Quoted => 'info',
            self::Won => 'success',
            self::Invalid => 'gray',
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
