<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\BankTransferReminder;
use App\Mail\BankTransferReminderAlert;
use App\Mail\DepositReceived;
use App\Mail\LatePaymentAlert;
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
use App\Support\Money;
use App\Support\Notifications;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Every order status change goes through here, so the history,
 * stock and emails stay consistent.
 */
class OrderService
{
    /**
     * Records a confirmed online payment (Stripe, PayPal, test payment). Safe to call more than once
     * for the same payment (browser return and webhook both arrive).
     *
     * @return bool false when the amount or currency does not match the order.
     */
    public function markPaid(Order $order, string $gateway, ?string $reference, int $amount, string $currency): bool
    {
        $currency = strtoupper($currency);

        $result = DB::transaction(function () use ($order, $gateway, $reference, $amount, $currency): string {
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

            $payment->fill(['amount' => $amount, 'currency' => $currency, 'status' => Payment::STATUS_SUCCEEDED, 'received_at' => now()]);

            // Staff are collecting this order by bank transfer (a deposit or part of it arrived), so online
            // payment was switched off; a payment started before that is kept on record for a refund only.
            if ($order->amount_paid > 0 && in_array($order->status, [OrderStatus::Pending, OrderStatus::InProduction], true)) {
                $payment->kind = Payment::KIND_UNAPPLIED;
                $order->payments()->save($payment);
                $order->history()->create([
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'note' => 'Payment of '.Money::format($amount).' received with '.self::gatewayName($gateway).' while the order was being paid by bank transfer. '
                        .'It is not counted towards the amount due. Refund it in '.self::gatewayName($gateway).'.',
                ]);
                Log::warning('Online payment received for an order paid by bank transfer.', ['order' => $order->number, 'gateway' => $gateway]);

                return 'unapplied';
            }

            $order->payments()->save($payment);

            if ($order->status !== OrderStatus::Pending) {
                // E.g. a delayed webhook for an order that already expired.
                $order->update(['paid_at' => now(), 'amount_paid' => $order->amount_paid + $amount]);
                $order->history()->create([
                    'from_status' => $order->status,
                    'to_status' => $order->status,
                    'note' => "Payment received after the order was {$order->status->value}. Refund it in ".self::gatewayName($gateway).'.',
                ]);
                Log::warning('Payment received for an order that is no longer pending.', ['order' => $order->number]);

                return 'late';
            }

            $this->transition($order, OrderStatus::Paid, 'Paid with '.self::gatewayName($gateway).'.', null, [
                'paid_at' => now(),
                'amount_paid' => $amount,
                'payment_method' => $gateway,
                'expires_at' => null,
            ]);

            return 'paid';
        });

        if ($result === 'paid') {
            $this->sendPaidMails($order->refresh());
        }

        if ($result === 'unapplied') {
            $order->refresh();

            foreach (Notifications::orderRecipients() as $to) {
                Mail::to($to)->queue(new LatePaymentAlert($order, $gateway, $amount));
            }
        }

        return $result !== 'mismatch';
    }

    /**
     * Staff record money that arrived by bank transfer (订单详情 → 登记收款, 确认收款).
     * Reaching the deposit starts production (生产中; the customer gets DepositReceived); reaching the total
     * makes the order Paid with the same e-mails as an online payment. A smaller amount is recorded and the
     * order keeps waiting. Once money has arrived the order no longer expires and online payment is off.
     *
     * @throws InvalidArgumentException when the order takes no payments or the amount is not between 1 cent and what is due.
     */
    public function recordManualPayment(Order $order, int $amount, CarbonInterface $receivedAt, ?string $reference, ?string $note, Admin $by): Payment
    {
        $reference = filled($reference) ? trim((string) $reference) : null;
        $note = filled($note) ? trim((string) $note) : null;

        [$payment, $milestone] = DB::transaction(function () use ($order, $amount, $receivedAt, $reference, $note, $by): array {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->takesManualPayments()) {
                throw new InvalidArgumentException("Order {$locked->number} is not waiting for a payment.");
            }

            if ($amount <= 0 || $amount > $locked->balanceDue()) {
                throw new InvalidArgumentException("A payment for order {$locked->number} must be between 1 and {$locked->balanceDue()} cents, got {$amount}.");
            }

            $depositOpen = $locked->hasDeposit() && $locked->deposit_paid_at === null;
            $paid = $locked->amount_paid + $amount;

            $milestone = match (true) {
                $paid >= $locked->total => 'paid',
                $depositOpen && $paid >= $locked->deposit_amount => 'deposit',
                default => null,
            };

            $kind = match (true) {
                $milestone === 'paid' => $locked->amount_paid === 0 ? Payment::KIND_FULL : Payment::KIND_BALANCE,
                $depositOpen => Payment::KIND_DEPOSIT,
                $locked->hasDeposit() => Payment::KIND_BALANCE,
                default => Payment::KIND_PARTIAL,
            };

            $payment = $locked->payments()->create([
                'gateway' => 'bank_transfer',
                'kind' => $kind,
                'reference' => $reference,
                'amount' => $amount,
                'currency' => $locked->currency,
                'status' => Payment::STATUS_SUCCEEDED,
                'admin_id' => $by->id,
                'note' => $note,
                'received_at' => $receivedAt,
            ]);

            $history = $this->manualPaymentNote($payment, $milestone, $depositOpen ? $locked->deposit_amount - $paid : 0, $locked->total - $paid);

            // Money arrived: the order no longer expires (orders:expire-unpaid skips it) and takes no online payment.
            $attributes = ['amount_paid' => $paid, 'payment_method' => 'bank_transfer', 'expires_at' => null, 'payment_reminder_sent_at' => null];

            if ($milestone === 'paid') {
                $this->transition($locked, OrderStatus::Paid, $history, $by, [...$attributes, 'paid_at' => now()]);
            } elseif ($milestone === 'deposit') {
                $this->transition($locked, OrderStatus::InProduction, $history, $by, [...$attributes, 'deposit_paid_at' => now()]);
            } else {
                $this->recordWithoutStatusChange($locked, $attributes, $history, $by);
            }

            return [$payment, $milestone];
        });

        $order->refresh();

        if ($milestone === 'deposit') {
            Mail::to($order->email)->queue(new DepositReceived($order, $order->amount_paid, $order->balanceDue()));
        }

        if ($milestone === 'paid') {
            $this->sendPaidMails($order);
        }

        return $payment;
    }

    /**
     * Bank transfer arrived: an admin confirms everything still due in one go (订单详情 → 确认收款).
     * For a checkout order that is the whole total: it becomes Paid and the customer gets the order confirmation.
     *
     * @throws InvalidArgumentException when the order is not a bank transfer order with money still due.
     */
    public function confirmManualPayment(Order $order, ?string $reference, ?string $note, Admin $admin): void
    {
        $order->refresh();

        if (! $order->awaitsManualPayment()) {
            throw new InvalidArgumentException("Order {$order->number} is not waiting for a bank transfer.");
        }

        $this->recordManualPayment($order, $order->balanceDue(), now(), $reference, $note, $admin);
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
            ->where('amount_paid', 0)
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

            foreach (Notifications::orderRecipients() as $to) {
                Mail::to($to)->queue(new BankTransferReminderAlert($order));
            }
        }

        return $sent;
    }

    /**
     * Cancels unpaid orders whose payment window has passed and tells the customer and the shop.
     * Orders that received any money (a deposit or part of it) are never canceled automatically.
     *
     * @return int number of orders actually canceled (not the ones paid or given a new deadline meanwhile)
     */
    public function expireUnpaid(): int
    {
        $expired = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('amount_paid', 0)
            ->where('expires_at', '<', now())
            ->pluck('id');

        $canceled = 0;

        foreach ($expired as $id) {
            $order = DB::transaction(function () use ($id): ?Order {
                $locked = Order::query()->lockForUpdate()->find($id);

                // Paid (or partly), canceled or given a new deadline since the list was read.
                if ($locked === null || $locked->status !== OrderStatus::Pending || $locked->amount_paid > 0 || $locked->expires_at === null || $locked->expires_at->isFuture()) {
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

            foreach (Notifications::orderRecipients() as $to) {
                Mail::to($to)->queue(new OrderExpiredAlert($order));
            }
        }

        return $canceled;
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
     * The order is paid in full: the customer's confirmation and the shop's alert (every 订单通知邮箱).
     */
    private function sendPaidMails(Order $order): void
    {
        Mail::to($order->email)->queue(new OrderConfirmation($order));

        foreach (Notifications::orderRecipients() as $to) {
            Mail::to($to)->queue(new NewOrderAlert($order));
        }
    }

    /**
     * History note for a payment staff recorded, e.g. "Deposit received: $13.50 by bank transfer,
     * received 2027-01-18, bank reference HSBC-1. Balance due: $31.50." followed by the staff note.
     */
    private function manualPaymentNote(Payment $payment, ?string $milestone, int $depositDue, int $balanceDue): string
    {
        $label = match (true) {
            $payment->kind === Payment::KIND_FULL => 'Paid in full',
            $milestone === 'deposit' => 'Deposit received',
            $milestone === 'paid' => 'Balance received',
            default => 'Payment received',
        };

        $due = match (true) {
            $payment->kind === Payment::KIND_FULL => null,
            $milestone === 'paid' => 'Paid in full.',
            $depositDue > 0 => 'Deposit still due: '.Money::format($depositDue).'.',
            default => 'Balance due: '.Money::format($balanceDue).'.',
        };

        $received = "{$label}: ".Money::format($payment->amount).' by bank transfer, received '.$payment->received_at->format('Y-m-d')
            .($payment->reference !== null ? ', bank reference '.$payment->reference : '').'.';

        return implode(' ', array_filter([$received, $due, $payment->note], fn (?string $part): bool => $part !== null));
    }

    /**
     * A payment that leaves the status as it is still gets a history row, so the timeline shows every payment.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function recordWithoutStatusChange(Order $order, array $attributes, string $note, Admin $admin): void
    {
        $order->fill($attributes)->save();

        $order->history()->create([
            'from_status' => $order->status,
            'to_status' => $order->status,
            'note' => $note,
            'admin_id' => $admin->id,
        ]);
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
     * The note reminds staff to refund what was paid (online in the provider, bank transfers by amount).
     */
    private function cancelLocked(Order $locked, ?string $note, ?Admin $admin): void
    {
        if ($locked->status === OrderStatus::Paid && $locked->payment_method !== 'bank_transfer') {
            $note = trim($note.' Refund the payment in '.self::gatewayName($locked->payment_method).'.');
        } elseif ($locked->amount_paid > 0) {
            $note = trim($note.' Refund the '.Money::format($locked->amount_paid).' already received.');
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
