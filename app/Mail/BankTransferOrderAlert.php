<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the shop (新订单通知邮箱): a bank transfer order is waiting for the money.
 */
class BankTransferOrderAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "新银行转账订单 #{$this->order->number} 待收款");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.bank-transfer-alert');
    }
}
