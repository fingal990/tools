<?php

namespace App\Http\Controllers\Admin;

use App\Mail\CustomerReply;
use App\Models\ContactMessage;
use App\Models\FollowUpNote;
use App\Models\Quote;
use App\Services\Sales\FollowUp;
use App\Services\Sales\ReplyComposer;
use App\Support\Admin\MailDiagnostics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * 询盘和报价单详情页的「回复客户」：当场把邮件发给客户（CustomerReply，不排队），发送成功后才用 FollowUp::reply() 记下来。
 * channel = external 是发信服务器没配好时的「我已回复」：管理员用自己的邮箱发了，这里只记录，不发邮件。
 * 发送失败或发信服务器没配好时什么都不记，带着写好的主题和正文回到详情页，显示原因。
 * 路由用命名限流器 customer-reply（每个管理员每分钟 20 次，AppServiceProvider）。
 */
class CustomerReplyController extends AdminController
{
    public function inquiry(Request $request, ContactMessage $contactMessage, FollowUp $followUp, ReplyComposer $composer, MailDiagnostics $diagnostics): RedirectResponse
    {
        return $this->reply($request, $contactMessage, route('admin.contact-messages.show', $contactMessage), $followUp, $composer, $diagnostics);
    }

    public function quote(Request $request, Quote $quote, FollowUp $followUp, ReplyComposer $composer, MailDiagnostics $diagnostics): RedirectResponse
    {
        return $this->reply($request, $quote, route('admin.quotes.show', $quote), $followUp, $composer, $diagnostics);
    }

    private function reply(Request $request, ContactMessage|Quote $lead, string $page, FollowUp $followUp, ReplyComposer $composer, MailDiagnostics $diagnostics): RedirectResponse
    {
        $this->authorize('update', $lead);
        // 还没提交询盘的报价单没有联系方式
        abort_if(blank($lead->email), 404);

        $data = $request->validate([
            'channel' => ['required', Rule::in([FollowUpNote::CHANNEL_EMAIL, FollowUpNote::CHANNEL_EXTERNAL])],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ], [], ['channel' => '发送方式', 'subject' => '邮件主题', 'body' => '正文']);

        $admin = $this->admin();
        $values = $composer->values($lead, $admin);
        $subject = $composer->fill(trim($data['subject']), $values);
        $body = $composer->fill(str_replace("\r\n", "\n", $data['body']), $values);
        $back = redirect()->to($page.'#customer-reply');

        if ($data['channel'] === FollowUpNote::CHANNEL_EMAIL) {
            if (! $diagnostics->mailer()['delivers']) {
                return $back->withInput()->with('reply_error', '发信服务器还没配好，邮件没有发出，也没有记录。请复制内容，用自己的邮箱发给客户，再点「我已回复」。');
            }
            try {
                Mail::to(new Address((string) $lead->email, (string) $lead->name))->send(new CustomerReply($subject, $body, $admin));
            } catch (Throwable $e) {
                report($e);

                return $back->withInput()->with('reply_error', '发送失败，邮件没有发出，也没有记录。写好的主题和正文还在下面，可以稍后再点「发送」；一直发不出去请联系技术人员。错误信息：'.MailDiagnostics::safeMessage($e));
            }
        }

        $followUp->reply($lead, $admin, $subject, $body, $data['channel']);

        return $back->with('success', $data['channel'] === FollowUpNote::CHANNEL_EMAIL
            ? "邮件已发给 {$lead->email}。"
            : "已记下：你用自己的邮箱回复了 {$lead->email}。");
    }
}
