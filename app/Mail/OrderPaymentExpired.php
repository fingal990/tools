<?php

namespace App\Mail;

use App\Models\Order;
use App\Support\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the customer (English): the order was canceled automatically because the payment did not
 * arrive before the deadline (orders:expire-unpaid). Replies go to the shop.
 */
class OrderPaymentExpired extends Mailable implements ShouldQueue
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
            subject: "Your order #{$this->order->number} was canceled",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.payment-expired');
    }
}
