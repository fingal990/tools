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
 * To the shop (订单通知邮箱): an online payment arrived for an order staff are collecting by bank transfer
 * (e.g. in production). It was recorded but not counted; someone has to refund it in the provider.
 */
class LatePaymentAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public string $gateway, public int $amount)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "订单 #{$this->order->number} 收到一笔网上付款，需要退款");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.late-payment-alert');
    }
}
