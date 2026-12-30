<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\NewOrderAlert;
use App\Mail\OrderConfirmation;
use App\Mail\OrderShipped;
use App\Models\Admin;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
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

            if ($alertEmail = config('shop.order_notification_email')) {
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
            $wasPaid = $locked->status === OrderStatus::Paid;

            if ($wasPaid) {
                $note = trim($note.' Refund the payment in '.self::gatewayName($locked->payment_method).'.');
            }

            $this->transition($locked, OrderStatus::Canceled, $note, $admin, ['canceled_at' => now(), 'expires_at' => null]);
            $this->restock($locked);

            // A canceled order gives its coupon use back.
            if ($locked->coupon_id !== null) {
                Coupon::query()->whereKey($locked->coupon_id)->where('times_used', '>', 0)->decrement('times_used');
            }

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
     * Cancels unpaid orders whose payment window has passed.
     *
     * @return int number of canceled orders
     */
    public function expireUnpaid(): int
    {
        $expired = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('expires_at', '<', now())
            ->get();

        foreach ($expired as $order) {
            try {
                $this->cancel($order, 'Payment was not completed in time.');
            } catch (InvalidArgumentException) {
                // Paid in the meantime.
            }
        }

        return $expired->count();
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
