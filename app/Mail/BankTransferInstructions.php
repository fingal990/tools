<?php

namespace App\Mail;

use App\Models\Order;
use App\Payments\BankTransferGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the customer: how to pay a bank transfer order (bank details, amount, reference, deadline).
 */
class BankTransferInstructions extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Payment details for order #{$this->order->number}");
    }

    public function content(): Content
    {
        $gateway = app(BankTransferGateway::class);

        return new Content(markdown: 'mail.orders.bank-transfer', with: [
            'bankDetails' => $gateway->bankDetails(),
            'instructions' => $gateway->instructions(),
        ]);
    }
}
