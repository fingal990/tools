<?php

namespace App\Models;

use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Support\Money;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'code', 'name', 'type', 'value', 'min_subtotal', 'is_automatic', 'once_per_customer',
    'usage_limit', 'times_used', 'starts_at', 'ends_at', 'is_active',
])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon): void {
            $coupon->code = filled($coupon->code) ? Str::upper(trim($coupon->code)) : null;
        });
    }

    public function isRunning(): bool
    {
        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    /**
     * Why this coupon cannot be used for the cart, or null when it can.
     */
    public function rejectionReason(int $subtotal, ?string $email): ?string
    {
        if (! $this->isRunning()) {
            return 'This code is not valid.';
        }

        if ($this->usage_limit !== null && $this->times_used >= $this->usage_limit) {
            return 'This code has been used up.';
        }

        if ($this->min_subtotal !== null && $subtotal < $this->min_subtotal) {
            return 'Spend at least '.Money::format($this->min_subtotal).' to use this code.';
        }

        if ($this->once_per_customer && filled($email) && $this->usedBy($email)) {
            return 'You have already used this code.';
        }

        return null;
    }

    /**
     * Discount in cents on the items (first) and on shipping (second).
     *
     * @return array{0: int, 1: int}
     */
    public function discountFor(int $subtotal, int $shipping): array
    {
        return match ($this->type) {
            CouponType::Percent => [(int) round($subtotal * min(100, $this->value) / 100), 0],
            CouponType::Fixed => [min($this->value, $subtotal), 0],
            CouponType::FreeShipping => [0, $shipping],
        };
    }

    /**
     * "20% off", "$10.00 off" or "Free shipping".
     */
    public function summary(): string
    {
        return match ($this->type) {
            CouponType::Percent => "{$this->value}% off",
            CouponType::Fixed => Money::format($this->value).' off',
            CouponType::FreeShipping => 'Free shipping',
        };
    }

    private function usedBy(string $email): bool
    {
        return Order::query()
            ->where('coupon_id', $this->id)
            ->where('email', $email)
            ->where('status', '!=', OrderStatus::Canceled)
            ->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'min_subtotal' => 'integer',
            'is_automatic' => 'boolean',
            'once_per_customer' => 'boolean',
            'usage_limit' => 'integer',
            'times_used' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
