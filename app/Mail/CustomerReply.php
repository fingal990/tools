<?php

namespace App\Mail;

use App\Models\Admin;
use App\Support\StoreSettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * 业务员在后台「回复客户」写的邮件（英文，纯文本正文）。发件人是店铺的发信地址、名称是店铺名称；
 * 客户点回复时回到业务员的邮箱；最后加业务员和店铺的签名。
 * 不排队：在请求里用 Mail::send() 当场发出，失败时调用方能告诉管理员原因（见 CustomerReplyController）。
 * $file 留给以后附上文件（例如形式发票 PDF）。
 */
class CustomerReply extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $body,
        public Admin $salesperson,
        public ?Attachment $file = null,
    ) {
        // 在后台请求里当场发出，那时界面语言是中文；客户邮件（页脚、lang）要用英文
        $this->locale('en');
    }

    public function envelope(): Envelope
    {
        $from = config('mail.from.address');

        return new Envelope(
            from: filled($from) ? new Address((string) $from, (string) config('app.name')) : null,
            replyTo: [new Address($this->salesperson->email, $this->salesperson->name)],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        $store = app(StoreSettings::class);
        $website = (string) config('app.url');

        return new Content(markdown: 'mail.customer-reply', text: 'mail.customer-reply-text', with: [
            // 空行分段，段内的换行保留
            'paragraphs' => preg_split('/\R[ \t]*\R\s*/u', trim($this->body)) ?: [],
            'storeName' => (string) config('app.name'),
            'phone' => $store->get('phone'),
            'whatsapp' => $store->get('whatsapp_number'),
            'website' => $website,
            'websiteLabel' => preg_replace('#^https?://(www\.)?#i', '', rtrim($website, '/')),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->file ? [$this->file] : [];
    }
}
