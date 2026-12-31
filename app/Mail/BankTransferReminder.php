<?php

namespace App\Mail;

use App\Models\Order;
use App\Payments\BankTransferGateway;
use App\Support\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the customer (English): the bank transfer deadline is close and the money has not arrived
 * (orders:expire-unpaid, 设置 → 支付方式 → 到期前多少小时提醒). Replies go to the shop.
 */
class BankTransferReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $replyTo = app(StoreSettings::class)->get('contact_email') ?: config('shop.order_notification_email');

        return new Envelope(
            replyTo: filled($replyTo) ? [new Address($replyTo, config('app.name'))] : [],
            subject: "Payment reminder for order #{$this->order->number}",
        );
    }

    public function content(): Content
    {
        $gateway = app(BankTransferGateway::class);

        return new Content(markdown: 'mail.orders.bank-transfer-reminder', with: [
            'bankDetails' => $gateway->bankDetails(),
            'instructions' => $gateway->instructions(),
        ]);
    }
}
