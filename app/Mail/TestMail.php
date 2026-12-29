<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 店铺设置「发送测试邮件」：同步发送（不排队），用来确认 SMTP 配置可用。
 */
class TestMail extends Mailable
{
    public function __construct(public string $adminName = '') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' 测试邮件');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.test');
    }
}
