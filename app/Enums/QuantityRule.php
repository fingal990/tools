<?php

namespace App\Enums;

/**
 * 报价配套清单的数量规则。rule_value 是规则里的 N。
 */
enum QuantityRule: string
{
    /** 每 N 个箱体配 1 个：ceil(箱体数 / N)，例如接收卡、电源、电源线 */
    case PerCabinets = 'per_cabinets';
    /** 每块屏固定 N 个，例如发送卡 */
    case PerScreen = 'per_screen';
    /** 每 N 个像素配 1 个：ceil(总像素 / N)，例如网线（一个网口带载） */
    case PerPixels = 'per_pixels';
    /** 选配：不计数量，只显示说明 */
    case Optional = 'optional';

    public function label(): string
    {
        return match ($this) {
            self::PerCabinets => '每 N 个箱体配 1 个',
            self::PerScreen => '每块屏固定 N 个',
            self::PerPixels => '每 N 个像素配 1 个',
            self::Optional => '选配（只显示说明）',
        };
    }

    public function needsValue(): bool
    {
        return $this !== self::Optional;
    }

    /**
     * Quantity for a screen of $cabinets cabinets and $pixels dots.
     */
    public function quantity(?int $value, int $cabinets, int $pixels): ?int
    {
        $n = max(1, (int) $value);

        return match ($this) {
            self::PerCabinets => (int) ceil($cabinets / $n),
            self::PerScreen => $n,
            self::PerPixels => (int) ceil($pixels / $n),
            self::Optional => null,
        };
    }

    /**
     * "1 per cabinet", "1 per 12 cabinets", "2 per screen".
     */
    public function storefrontLabel(?int $value): string
    {
        $n = max(1, (int) $value);

        return match ($this) {
            self::PerCabinets => $n === 1 ? '1 per cabinet' : "1 per {$n} cabinets",
            self::PerScreen => "{$n} per screen",
            self::PerPixels => '1 per '.number_format($n).' pixels',
            self::Optional => 'Optional',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->label()])->all();
    }
}
