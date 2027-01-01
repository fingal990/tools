<?php

namespace App\Mail;

use App\Models\Admin;
use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 提醒管理员：有询盘指派给了他（assignedBy 为 null 时是新询盘轮流分配给他）。直接回复这封邮件就是回复顾客。
 */
class InquiryAssigned extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contactMessage, public ?Admin $assignedBy = null)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: ($this->assignedBy ? '询盘已指派给你：' : '新询盘自动分配给你：').$this->contactMessage->name.($this->contactMessage->product ? "（{$this->contactMessage->product->name}）" : ''),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.inquiry-assigned');
    }
}
