<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'number', 'token', 'user_id', 'email', 'status', 'currency',
    'subtotal', 'discount_total', 'shipping_total', 'tax_total', 'total', 'coupon_id', 'coupon_code',
    'shipping_address', 'shipping_method_id', 'shipping_method_name',
    'tax_name', 'tax_rate', 'payment_method',
    'tracking_number', 'tracking_url', 'customer_note',
    'expires_at', 'payment_reminder_sent_at', 'paid_at', 'shipped_at', 'canceled_at',
])]
class Order extends Model
{
    /**
     * Order numbers start here so the first order is not "#1".
     */
    public const NUMBER_OFFSET = 100000;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->oldest('id');
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->oldest('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /**
     * Orders that count as sales: paid, and not canceled or refunded since.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeRevenue(Builder $query): void
    {
        $query->whereNotNull('paid_at')
            ->whereNotIn('status', [OrderStatus::Canceled, OrderStatus::Refunded]);
    }

    /**
     * Unpaid bank transfer order: an admin can confirm the payment (确认收款).
     */
    public function awaitsManualPayment(): bool
    {
        return $this->status === OrderStatus::Pending && $this->paid_at === null && $this->payment_method === 'bank_transfer';
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === OrderStatus::Pending
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Address lines for display, without empty parts.
     *
     * @return list<string>
     */
    public function shippingAddressLines(): array
    {
        return (new Address($this->shipping_address ?? []))->lines();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'shipping_total' => 'integer',
            'tax_total' => 'integer',
            'total' => 'integer',
            'shipping_address' => 'array',
            'tax_rate' => 'decimal:3',
            'expires_at' => 'datetime',
            'payment_reminder_sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }
}
