<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\BankTransferReminder;
use App\Mail\BankTransferReminderAlert;
use App\Mail\NewOrderAlert;
use App\Mail\OrderConfirmation;
use App\Mail\OrderExpiredAlert;
use App\Mail\OrderPaymentExpired;
use App\Mail\OrderShipped;
use App\Models\Admin;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Payments\BankTransferGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Every order status change goes through here, so the history,
 * stock and emails stay consistent.
 */
class OrderService
{
    /**
     * Records a confirmed payment. Safe to call more than once for the same
     * payment (browser return and webhook both arrive).
     *
     * @return bool false when the amount or currency does not match the order.
     */
    public function markPaid(Order $order, string $gateway, ?string $reference, int $amount, string $currency, ?Admin $admin = null, ?string $note = null): bool
    {
        $currency = strtoupper($currency);

        $result = DB::transaction(function () use ($order, $gateway, $reference, $amount, $currency, $admin, $note): string {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->paid_at !== null) {
                return 'already-paid';
            }

            if ($amount !== $order->total || $currency !== $order->currency) {
                Log::error('Payment amount does not match the order.', [
                    'order' => $order->number,
                    'gateway' => $gateway,
                    'reference' => $reference,
                    'paid' => "{$amount} {$currency}",
                    'expected' => "{$order->total} {$order->currency}",
                ]);

                return 'mismatch';
            }

            $payment = $order->payments()->where('gateway', $gateway)->where('reference', $reference)->first()
                ?? new Payment(['gateway' => $gateway, 'reference' => $reference]);

            $payment->fill(['amount' => $amount, 'currency' => $currency, 'status' => Payment::STATUS_SUCCEEDED]);
            $order->payments()->save($payment);

            if ($order->status !== OrderStatus::Pending) {
                // E.g. a delayed webhook for an order that already expired.
                $order->update(['paid_at' => now()]);
                $order->history()->create([
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'note' => "Payment received after the order was {$order->status->value}. Refund it in ".self::gatewayName($gateway).'.',
                ]);
                Log::warning('Payment received for an order that is no longer pending.', ['order' => $order->number]);

                return 'late';
            }

            $this->transition($order, OrderStatus::Paid, trim('Paid with '.self::gatewayName($gateway).'. '.$note), $admin, [
                'paid_at' => now(),
                'payment_method' => $gateway,
                'expires_at' => null,
            ]);

            return 'paid';
        });

        if ($result === 'paid') {
            $order->refresh();

            Mail::to($order->email)->queue(new OrderConfirmation($order));

            if ($alertEmail = self::staffEmail()) {
                Mail::to($alertEmail)->queue(new NewOrderAlert($order));
            }
        }

        return $result !== 'mismatch';
    }

    /**
     * Bank transfer arrived: an admin marks the order as paid (订单详情 → 确认收款).
     * The customer gets the usual order confirmation.
     *
     * @throws InvalidArgumentException when the order is not an unpaid bank transfer order.
     */
    public function confirmManualPayment(Order $order, ?string $reference, ?string $note, Admin $admin): void
    {
        $order->refresh();

        if (! $order->awaitsManualPayment()) {
            throw new InvalidArgumentException("Order {$order->number} is not waiting for a bank transfer.");
        }

        $reference = filled($reference) ? trim((string) $reference) : 'manual-'.Str::lower(Str::random(10));
        $details = 'Confirmed by staff, bank reference '.$reference.'.'.(filled($note) ? ' '.trim((string) $note) : '');

        $this->markPaid($order, 'bank_transfer', $reference, $order->total, $order->currency, $admin, $details);
    }

    public function ship(Order $order, ?string $trackingNumber = null, ?string $trackingUrl = null, ?Admin $admin = null): void
    {
        DB::transaction(fn () => $this->transition($order, OrderStatus::Shipped, null, $admin, [
            'shipped_at' => now(),
            'tracking_number' => $trackingNumber,
            'tracking_url' => $trackingUrl,
        ]));

        Mail::to($order->email)->queue(new OrderShipped($order->fresh()));
    }

    public function complete(Order $order, ?Admin $admin = null): void
    {
        DB::transaction(fn () => $this->transition($order, OrderStatus::Completed, null, $admin));
    }

    /**
     * Cancels the order and puts its items back in stock.
     */
    public function cancel(Order $order, ?string $note = null, ?Admin $admin = null): void
    {
        DB::transaction(function () use ($order, $note, $admin): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->cancelLocked($locked, $note, $admin);

            $order->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Records a refund made in the payment provider's dashboard. Stock is not
     * returned automatically because the goods may already be shipped.
     */
    public function refund(Order $order, ?string $note = null, ?Admin $admin = null): void
    {
        DB::transaction(fn () => $this->transition($order, OrderStatus::Refunded, $note, $admin));
    }

    /**
     * Bank transfer orders whose deadline is within the reminder window (设置 → 支付方式 →
     * 到期前多少小时提醒) and that were not reminded yet: the customer gets the bank details
     * again, the shop a copy. Once per deadline (a new deadline clears payment_reminder_sent_at).
     *
     * @return int number of reminders sent
     */
    public function sendPaymentReminders(): int
    {
        $due = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('payment_method', 'bank_transfer')
            ->whereNull('paid_at')
            ->whereNull('payment_reminder_sent_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addHours(app(BankTransferGateway::class)->remindHours()))
            ->get();

        $sent = 0;

        foreach ($due as $order) {
            // Claim the reminder first, so two runs never send it twice.
            $claimed = Order::query()->whereKey($order->id)->whereNull('payment_reminder_sent_at')->update(['payment_reminder_sent_at' => now()]);

            if ($claimed === 0) {
                continue;
            }

            $sent++;
            Mail::to($order->email)->queue(new BankTransferReminder($order));

            if ($alertEmail = self::staffEmail()) {
                Mail::to($alertEmail)->queue(new BankTransferReminderAlert($order));
            }
        }

        return $sent;
    }

    /**
     * Cancels unpaid orders whose payment window has passed and tells the customer and the shop.
     *
     * @return int number of orders actually canceled (not the ones paid or given a new deadline meanwhile)
     */
    public function expireUnpaid(): int
    {
        $expired = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('expires_at', '<', now())
            ->pluck('id');

        $canceled = 0;

        foreach ($expired as $id) {
            $order = DB::transaction(function () use ($id): ?Order {
                $locked = Order::query()->lockForUpdate()->find($id);

                // Paid, canceled or given a new deadline since the list was read.
                if ($locked === null || $locked->status !== OrderStatus::Pending || $locked->expires_at === null || $locked->expires_at->isFuture()) {
                    return null;
                }

                $this->cancelLocked($locked, 'Payment was not completed in time.', null);

                return $locked;
            });

            if ($order === null) {
                continue;
            }

            $canceled++;
            Mail::to($order->email)->queue(new OrderPaymentExpired($order));

            if ($alertEmail = self::staffEmail()) {
                Mail::to($alertEmail)->queue(new OrderExpiredAlert($order));
            }
        }

        return $canceled;
    }

    /**
     * Where order e-mails for the shop go (店铺设置 → 邮件与安全 → 新订单通知邮箱); null = none.
     */
    private static function staffEmail(): ?string
    {
        return filled($email = config('shop.order_notification_email')) ? (string) $email : null;
    }

    public static function gatewayName(?string $gateway): string
    {
        return match ($gateway) {
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            'bank_transfer' => 'Bank transfer (T/T)',
            'fake' => 'Test payment',
            default => (string) $gateway,
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws InvalidArgumentException when the status change is not allowed.
     */
    private function transition(Order $order, OrderStatus $to, ?string $note, ?Admin $admin, array $attributes = []): void
    {
        $order->refresh();
        $from = $order->status;

        if (! $from->canChangeTo($to)) {
            throw new InvalidArgumentException("Order {$order->number} cannot change from {$from->value} to {$to->value}.");
        }

        $order->fill([...$attributes, 'status' => $to])->save();

        $order->history()->create([
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note !== '' ? $note : null,
            'admin_id' => $admin?->id,
        ]);
    }

    /**
     * Cancels an order the caller has locked: history, stock and the coupon use.
     */
    private function cancelLocked(Order $locked, ?string $note, ?Admin $admin): void
    {
        if ($locked->status === OrderStatus::Paid) {
            $note = trim($note.' Refund the payment in '.self::gatewayName($locked->payment_method).'.');
        }

        $this->transition($locked, OrderStatus::Canceled, $note, $admin, ['canceled_at' => now(), 'expires_at' => null]);
        $this->restock($locked);

        // A canceled order gives its coupon use back.
        if ($locked->coupon_id !== null) {
            Coupon::query()->whereKey($locked->coupon_id)->where('times_used', '>', 0)->decrement('times_used');
        }
    }

    private function restock(Order $order): void
    {
        foreach ($order->items as $item) {
            // Made-to-order lines did not take stock (null: older rows, before the column existed).
            if ($item->stock_reserved === false) {
                continue;
            }

            if ($item->product_variant_id !== null) {
                ProductVariant::query()->whereKey($item->product_variant_id)->increment('quantity', $item->quantity);
            } elseif ($item->product_id !== null) {
                Product::query()->whereKey($item->product_id)->increment('quantity', $item->quantity);
            }
        }
    }
}
