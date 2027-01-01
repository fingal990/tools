<?php

namespace App\Mail;

use App\Models\Order;
use App\Payments\BankTransferGateway;
use App\Support\Notifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the customer (English), only when staff tick 「发送订单邮件给客户」 on 后台开单: the order staff created or
 * changed, what to pay now (the deposit first, otherwise the total), the payment terms and the bank details.
 * Replies go to the shop.
 */
class AdminOrderCreated extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        // Sent from the admin, whose locale is Chinese.
        $this->locale('en');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $replyTo = Notifications::customerReplyTo();

        return new Envelope(
            replyTo: filled($replyTo) ? [new Address($replyTo, config('app.name'))] : [],
            subject: "Your order #{$this->order->number} is ready for payment",
        );
    }

    public function content(): Content
    {
        $gateway = app(BankTransferGateway::class);

        return new Content(markdown: 'mail.orders.admin-created', with: [
            'bankDetails' => $gateway->bankDetails(),
            'instructions' => $gateway->instructions(),
        ]);
    }
}
