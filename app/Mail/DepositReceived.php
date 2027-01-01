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
 * To the customer (English): staff recorded the deposit (订单详情 → 登记收款), the order is in production.
 * Says what arrived and what is still due, with the bank details for the balance. Replies go to the shop.
 * The amounts are passed in, so a balance recorded before the queue runs does not change this mail.
 */
class DepositReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public int $received, public int $balanceDue)
    {
        // Recorded in the admin, whose locale is Chinese.
        $this->locale('en');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $replyTo = Notifications::customerReplyTo();

        return new Envelope(
            replyTo: filled($replyTo) ? [new Address($replyTo, config('app.name'))] : [],
            subject: "Deposit received for order #{$this->order->number}",
        );
    }

    public function content(): Content
    {
        $gateway = app(BankTransferGateway::class);

        return new Content(markdown: 'mail.orders.deposit-received', with: [
            'bankDetails' => $gateway->bankDetails(),
            'instructions' => $gateway->instructions(),
        ]);
    }
}
