<?php

namespace App\Mail;

use App\Models\Quote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 通知店铺：顾客提交了在线报价单询盘。直接回复这封邮件就是回复顾客。
 */
class QuoteInquiryReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Quote $quote)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address((string) $this->quote->email, (string) $this->quote->name)],
            subject: "新的报价询盘 {$this->quote->number}：{$this->quote->name}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.quote-inquiry');
    }
}
