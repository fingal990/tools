<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReviewStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        if (app()->getLocale() === 'zh_CN') {
            return match ($this) {
                self::Pending => '待审核',
                self::Approved => '已通过',
                self::Rejected => '已拒绝',
            };
        }

        return match ($this) {
            self::Pending => 'Waiting for approval',
            self::Approved => 'Published',
            self::Rejected => 'Rejected',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'gray',
        };
    }
}
