<?php

namespace App\Mail;

use App\Models\ContactMessage;
use App\Support\StoreSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 给顾客的确认邮件（英文）：收到了留言或询盘，附上提交的内容和店铺联系方式。回复这封邮件会发到店铺联系邮箱。
 */
class InquiryConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contactMessage)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $replyTo = app(StoreSettings::class)->get('contact_email') ?: config('shop.order_notification_email');

        return new Envelope(
            replyTo: filled($replyTo) ? [new Address($replyTo, config('app.name'))] : [],
            subject: $this->contactMessage->source === ContactMessage::SOURCE_CONTACT
                ? 'We received your message'
                : 'We received your inquiry'.($this->contactMessage->product ? ' about '.$this->contactMessage->product->name : ''),
        );
    }

    public function content(): Content
    {
        $store = app(StoreSettings::class);

        return new Content(markdown: 'mail.inquiry-confirmation', with: [
            'contactEmail' => $store->get('contact_email'),
            'phone' => $store->get('phone'),
            'whatsapp' => $store->get('whatsapp_number'),
        ]);
    }
}
