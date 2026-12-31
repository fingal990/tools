<?php

namespace App\Mail;

use App\Models\Admin;
use App\Models\Quote;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 提醒管理员：有报价单指派给了他（assignedBy 为 null 时是顾客第一次提交后轮流分配给他）。
 * 顾客提交过询盘时，直接回复这封邮件就是回复顾客；还没提交的报价单没有顾客邮箱。
 */
class QuoteAssigned extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Quote $quote, public ?Admin $assignedBy = null)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->quote->email ? [new Address($this->quote->email, (string) $this->quote->name)] : [],
            subject: ($this->assignedBy ? '报价单已指派给你：' : '新报价单自动分配给你：').$this->quote->number.($this->quote->name ? "（{$this->quote->name}）" : ''),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.quote-assigned');
    }
}
