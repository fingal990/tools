<?php

namespace App\Payments;

use App\Mail\BankTransferInstructions;
use App\Mail\BankTransferOrderAlert;
use App\Models\Order;
use App\Support\Notifications;
use App\Support\StoreSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Bank transfer (T/T): the order waits for payment for a few days (设置 → 支付方式) while the
 * customer wires the money; an admin confirms it on the order page (确认收款).
 * Bank details come from 店铺设置 → 报价单 → 银行信息.
 */
class BankTransferGateway implements PaymentGateway
{
    public function __construct(private PaymentSettings $settings, private StoreSettings $store) {}

    public function id(): string
    {
        return 'bank_transfer';
    }

    public function label(): string
    {
        return __('Bank transfer (T/T)');
    }

    public function description(): ?string
    {
        return __('Pay by bank transfer within :days days. Our bank details are shown after you place the order.', ['days' => $this->days()]);
    }

    public function isConfigured(): bool
    {
        return $this->store->bankInfo() !== [];
    }

    public function isAvailable(): bool
    {
        return $this->isConfigured() && $this->settings->isEnabled($this->id());
    }

    public function days(): int
    {
        return (int) $this->settings->options($this->id())['days'];
    }

    /**
     * Hours before the deadline when orders:expire-unpaid sends the payment reminder.
     */
    public function remindHours(): int
    {
        return (int) $this->settings->options($this->id())['remind_hours'];
    }

    public function instructions(): ?string
    {
        return $this->settings->options($this->id())['instructions'];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function bankDetails(): array
    {
        return $this->store->bankInfo();
    }

    /**
     * Gives the customer time to transfer and sends the bank details. Back to the order page,
     * which shows them too.
     */
    public function start(Order $order): string
    {
        $order->update(['expires_at' => now()->addDays($this->days()), 'payment_reminder_sent_at' => null]);

        // Choosing bank transfer again (e.g. after trying a card) does not send the e-mails twice an hour.
        if (Cache::add("bank-transfer-mailed.{$order->id}", true, now()->addHour())) {
            Mail::to($order->email)->queue(new BankTransferInstructions($order));

            foreach (Notifications::orderRecipients() as $to) {
                Mail::to($to)->queue(new BankTransferOrderAlert($order));
            }
        }

        return route('orders.show', $order);
    }
}
