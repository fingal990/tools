<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        // Also sent when staff record the last bank transfer in the admin, whose locale is Chinese.
        $this->locale('en');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Order #{$this->order->number} confirmed");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.confirmation');
    }
}
