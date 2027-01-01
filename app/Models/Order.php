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
    'source', 'quote_id', 'created_by_admin_id', 'deposit_amount', 'amount_paid', 'deposit_paid_at', 'payment_terms',
])]
class Order extends Model
{
    /**
     * Order numbers start here so the first order is not "#1".
     */
    public const NUMBER_OFFSET = 100000;

    /**
     * orders.source: placed in the storefront checkout, or created by staff (后台开单).
     */
    public const SOURCE_CHECKOUT = 'checkout';

    public const SOURCE_ADMIN = 'admin';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'source' => self::SOURCE_CHECKOUT,
        'amount_paid' => 0,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The quotation a staff-created order was made from.
     *
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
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
     * 来源：网站下单 / 后台开单（订单列表和详情页）。
     */
    public function sourceLabel(): string
    {
        return $this->source === self::SOURCE_ADMIN ? '后台开单' : '网站下单';
    }

    /**
     * The status as shown everywhere (admin and storefront): a staff-created order waiting for its deposit reads
     * 待付订金 / "Awaiting deposit" instead of 待付款 / "Awaiting payment".
     */
    public function statusLabel(): string
    {
        if ($this->status === OrderStatus::Pending && $this->source === self::SOURCE_ADMIN && $this->hasDeposit() && $this->deposit_paid_at === null) {
            return app()->getLocale() === 'zh_CN' ? '待付订金' : 'Awaiting deposit';
        }

        return $this->status->getLabel();
    }

    /**
     * Staff may still change the lines and prices (后台开单 → 编辑): created in the admin, nothing received, still pending.
     */
    public function isEditableByStaff(): bool
    {
        return $this->source === self::SOURCE_ADMIN && $this->amount_paid === 0 && $this->status === OrderStatus::Pending;
    }

    /**
     * Staff can record a payment (登记收款): the order is waiting for money and something is still due.
     */
    public function takesManualPayments(): bool
    {
        return in_array($this->status, [OrderStatus::Pending, OrderStatus::InProduction], true) && $this->balanceDue() > 0;
    }

    /**
     * Bank transfer order with money still due: an admin can confirm the rest of it in one go (确认收款).
     */
    public function awaitsManualPayment(): bool
    {
        return $this->takesManualPayments() && $this->paid_at === null && $this->payment_method === 'bank_transfer';
    }

    /**
     * Staff-created orders and orders that already took money are paid by bank transfer only:
     * the customer sees the bank details and the amount due, never an online payment button.
     */
    public function collectsByBankTransfer(): bool
    {
        return ($this->source === self::SOURCE_ADMIN || $this->amount_paid > 0) && $this->takesManualPayments();
    }

    /**
     * The customer may pay online (Stripe, PayPal…): a storefront order, nothing received yet, still open.
     */
    public function acceptsOnlinePayment(): bool
    {
        return $this->source !== self::SOURCE_ADMIN && $this->amount_paid === 0 && $this->isAwaitingPayment();
    }

    /**
     * A deposit is set and is less than the total (paying it starts production).
     */
    public function hasDeposit(): bool
    {
        return $this->deposit_amount !== null && $this->deposit_amount > 0 && $this->deposit_amount < $this->total;
    }

    /**
     * What is still missing of the deposit; 0 once it is paid or when there is none.
     */
    public function depositDue(): int
    {
        return $this->hasDeposit() && $this->deposit_paid_at === null ? max(0, $this->deposit_amount - $this->amount_paid) : 0;
    }

    /**
     * Everything still to collect (待收).
     */
    public function balanceDue(): int
    {
        return max(0, $this->total - $this->amount_paid);
    }

    /**
     * The next payment to ask for: the rest of the deposit first, then the balance.
     */
    public function amountDueNow(): int
    {
        return $this->depositDue() ?: $this->balanceDue();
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
            'deposit_amount' => 'integer',
            'amount_paid' => 'integer',
            'shipping_address' => 'array',
            'tax_rate' => 'decimal:3',
            'expires_at' => 'datetime',
            'payment_reminder_sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'deposit_paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }
}
