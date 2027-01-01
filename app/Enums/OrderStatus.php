<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';

    /**
     * Deposit received, the goods are being made; the balance is due before shipping.
     */
    case InProduction = 'in_production';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Canceled = 'canceled';
    case Refunded = 'refunded';

    public function getLabel(): string
    {
        if (app()->getLocale() === 'zh_CN') {
            return match ($this) {
                self::Pending => '待付款',
                self::InProduction => '生产中',
                self::Paid => '已付款',
                self::Shipped => '已发货',
                self::Completed => '已完成',
                self::Canceled => '已取消',
                self::Refunded => '已退款',
            };
        }

        return match ($this) {
            self::Pending => 'Awaiting payment',
            self::InProduction => 'In production',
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
            self::InProduction => 'info',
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
            self::Pending => [self::InProduction, self::Paid, self::Canceled],
            self::InProduction => [self::Paid, self::Canceled],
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
