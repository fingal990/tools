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
 * To the shop (新订单通知邮箱): an unpaid order was canceled automatically after its deadline.
 */
class OrderExpiredAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "订单 #{$this->order->number} 超时未付款，已自动取消");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.expired-alert');
    }
}
