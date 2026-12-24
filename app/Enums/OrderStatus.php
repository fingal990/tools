<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Canceled = 'canceled';
    case Refunded = 'refunded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting payment',
            self::Paid => 'Paid',
            self::Shipped => 'Shipped',
            self::Completed => 'Completed',
            self::Canceled => 'Canceled',
            self::Refunded => 'Refunded',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Paid => 'info',
            self::Shipped => 'primary',
            self::Completed => 'success',
            self::Canceled, self::Refunded => 'gray',
        };
    }

    /**
     * Statuses this one may change to.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Canceled],
            self::Paid => [self::Shipped, self::Canceled, self::Refunded],
            self::Shipped => [self::Completed, self::Refunded],
            self::Completed => [self::Refunded],
            self::Canceled, self::Refunded => [],
        };
    }

    public function canChangeTo(self $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }
}
