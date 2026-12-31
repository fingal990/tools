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
 * To the shop (新订单通知邮箱): the customer of a bank transfer order got the payment reminder.
 */
class BankTransferReminderAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "转账订单 #{$this->order->number} 快到付款截止时间");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.bank-transfer-reminder-alert');
    }
}
