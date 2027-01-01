<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'gateway', 'kind', 'reference', 'amount', 'currency', 'status', 'admin_id', 'note', 'received_at'])]
class Payment extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCEEDED = 'succeeded';

    /**
     * payments.kind: what the money paid for.
     */
    public const KIND_FULL = 'full';

    public const KIND_DEPOSIT = 'deposit';

    public const KIND_BALANCE = 'balance';

    /**
     * Part of the total on an order without a deposit.
     */
    public const KIND_PARTIAL = 'partial';

    /**
     * An online payment that arrived while staff were collecting the order by bank transfer
     * (e.g. in production). Not counted in orders.amount_paid; it has to be refunded.
     */
    public const KIND_UNAPPLIED = 'unapplied';

    /**
     * The admin who recorded a bank transfer (登记收款); null for online payments.
     *
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /**
     * 收款记录里的类型。
     */
    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::KIND_DEPOSIT => '订金',
            self::KIND_BALANCE => '尾款',
            self::KIND_PARTIAL => '部分付款',
            self::KIND_UNAPPLIED => '未计入，需退款',
            default => '全款',
        };
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'received_at' => 'datetime',
        ];
    }
}
