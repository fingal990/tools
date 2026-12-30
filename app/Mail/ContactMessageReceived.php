<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 通知店铺有新的客户留言。直接回复这封邮件就是回复顾客。
 */
class ContactMessageReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contactMessage)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: match ($this->contactMessage->source) {
                ContactMessage::SOURCE_PRODUCT => "新的商品询盘：{$this->contactMessage->name}",
                ContactMessage::SOURCE_WIDGET => "新的在线客服询盘：{$this->contactMessage->name}",
                default => "新的客户留言：{$this->contactMessage->name}",
            },
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact-message');
    }
}
