<?php

namespace Tests\Feature\Admin;

use App\Enums\InquiryStatus;
use App\Enums\QuoteStatus;
use App\Enums\RolePreset;
use App\Mail\CustomerReply;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\FollowUpNote;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ReplyTemplate;
use App\Services\Quote\QuoteCalculator;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * 「回复客户」：在询盘和报价单详情页选模板、写主题和正文，当场发给客户（不排队）。发送成功后才记回复、首次回复时间并改状态；
 * 发送失败什么都不记，页面上显示原因；发信服务器没配好时提供「复制内容 / 用我的邮箱打开 / 我已回复」。
 */
class CustomerReplyTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ada;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.name' => 'Acme LED', 'mail.from.address' => 'noreply@acme.example']);
        $this->ada = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Ada', 'email' => 'ada@acme.example']);
        $this->actingAs($this->ada, 'admin');
    }

    /**
     * 发信方式能真正发出邮件（测试里 Mail::fake() 接住，不会真的发）。
     */
    private function mailDelivers(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
    }

    private function inquiry(array $attributes = []): ContactMessage
    {
        return ContactMessage::factory()->create(['name' => 'Jane Doe', 'email' => 'jane@example.com', ...$attributes]);
    }

    private function submittedQuote(): Quote
    {
        Storage::fake('public');
        $this->seed(DemoLedSeeder::class);
        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $quote = Quote::fromScreenQuote(app(QuoteCalculator::class)->forSize($cabinet, 2, 3), null, '127.0.0.1', 'Test');
        $quote->update(['status' => QuoteStatus::Submitted, 'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'submitted_at' => now()]);

        return $quote;
    }

    public function test_a_sent_reply_reaches_the_customer_and_is_recorded_as_the_first_response(): void
    {
        $this->mailDelivers();
        $inquiry = $this->inquiry();

        $this->get("/admin/contact-messages/{$inquiry->id}")->assertOk()
            ->assertSee('data-customer-reply', false)
            ->assertSee('回复客户')
            ->assertSee('感谢询盘')
            ->assertSee('发送报价')
            ->assertSee('跟进催问')
            // 模板在服务器上替换好占位符
            ->assertSee('Dear Jane Doe,')
            ->assertSee('My name is Ada')
            ->assertDontSee('{customer_name}')
            ->assertSee('data-reply-send', false)
            // 发送失败、或者打电话 / WhatsApp 回复了，也能记下来
            ->assertSee('data-reply-external', false)
            ->assertSee('我已用其他方式回复（电话、WhatsApp 或其他邮箱）')
            ->assertDontSee('发信服务器还没配好');

        $this->post("/admin/contact-messages/{$inquiry->id}/reply", [
            'channel' => 'email',
            'subject' => 'Your LED wall inquiry',
            'body' => "Dear Jane,\n\nThanks for your message.\nWe will call you tomorrow.\n\nBest regards,",
        ])->assertRedirect(route('admin.contact-messages.show', $inquiry).'#customer-reply')
            ->assertSessionHas('success', '邮件已发给 jane@example.com。');

        Mail::assertSent(CustomerReply::class, 1);
        Mail::assertSent(CustomerReply::class, function (CustomerReply $mail): bool {
            // 后台请求把界面语言换成了中文，客户邮件还是英文（页脚、lang）
            $this->assertSame('zh_CN', app()->getLocale());
            $mail->assertSeeInHtml('lang="en"', false);
            $mail->assertSeeInHtml('All rights reserved.');
            $mail->assertDontSeeInHtml('保留所有权利');
            $mail->assertSeeInHtml('Dear Jane,');
            $mail->assertSeeInHtml('Thanks for your message.<br>', false);
            $mail->assertSeeInText("Thanks for your message.\nWe will call you tomorrow.");
            // 签名：业务员和店铺
            $mail->assertSeeInText('Ada');
            $mail->assertSeeInText('Acme LED');
            $mail->assertSeeInHtml('mailto:ada@acme.example', false);

            return $mail->hasTo('jane@example.com', 'Jane Doe')
                && $mail->hasFrom('noreply@acme.example', 'Acme LED')
                && $mail->hasReplyTo('ada@acme.example', 'Ada')
                && $mail->hasSubject('Your LED wall inquiry');
        });

        $inquiry->refresh();
        $this->assertSame(InquiryStatus::Following, $inquiry->status);
        $this->assertNotNull($inquiry->first_responded_at);
        $this->assertNotNull($inquiry->last_activity_at);
        $reply = $inquiry->notes()->where('type', FollowUpNote::TYPE_REPLY)->sole();
        $this->assertSame($this->ada->id, $reply->admin_id);
        $this->assertSame("Dear Jane,\n\nThanks for your message.\nWe will call you tomorrow.\n\nBest regards,", $reply->body);
        // MySQL 的 JSON 列会重排键的顺序
        $this->assertEquals(['subject' => 'Your LED wall inquiry', 'recipient' => 'jane@example.com', 'channel' => 'email'], $reply->meta);
        $this->assertSame([FollowUpNote::TYPE_REPLY, FollowUpNote::TYPE_STATUS], $inquiry->notes()->pluck('type')->all());

        $this->get("/admin/contact-messages/{$inquiry->id}")
            ->assertSeeInOrder(['Ada 回复了客户：Your LED wall inquiry', '发给 jane@example.com', 'We will call you tomorrow.', '状态：新询盘 → 跟进中']);
        $this->get('/admin/contact-messages?status=following&assignee=all')->assertSee('Jane Doe');

        // 再回复一次：首次回复时间不变，状态不再改
        $first = $inquiry->first_responded_at;
        $this->travel(2)->hours();
        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'email', 'subject' => 'Price list', 'body' => 'Attached below.'])->assertRedirect();
        $inquiry->refresh();
        $this->assertEquals($first, $inquiry->first_responded_at);
        $this->assertTrue($inquiry->last_activity_at->greaterThan($first));
        $this->assertSame(2, $inquiry->notes()->where('type', FollowUpNote::TYPE_REPLY)->count());
        $this->assertSame(1, $inquiry->notes()->where('type', FollowUpNote::TYPE_STATUS)->count());
    }

    public function test_replying_to_a_quote_marks_it_contacted(): void
    {
        $this->mailDelivers();
        $quote = $this->submittedQuote();

        $this->get("/admin/quotes/{$quote->id}")->assertOk()
            ->assertSee('data-customer-reply', false)
            ->assertSee('Dear Ana Lopez,')
            ->assertSee($quote->number);

        $this->post("/admin/quotes/{$quote->id}/reply", ['channel' => 'email', 'subject' => 'Quotation {quote_number}', 'body' => 'Hi {customer_name}, here it is.'])
            ->assertRedirect(route('admin.quotes.show', $quote).'#customer-reply');

        // 手写的占位符发送时也替换
        Mail::assertSent(CustomerReply::class, fn (CustomerReply $mail) => $mail->hasTo('ana@example.com')
            && $mail->hasSubject("Quotation {$quote->number}")
            && $mail->body === 'Hi Ana Lopez, here it is.');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Contacted, $quote->status);
        $this->assertNotNull($quote->first_responded_at);
        $this->assertSame("Quotation {$quote->number}", $quote->notes()->where('type', FollowUpNote::TYPE_REPLY)->sole()->meta['subject']);
        $this->get("/admin/quotes/{$quote->id}")->assertSeeInOrder(["Ada 回复了客户：Quotation {$quote->number}", '状态：新询盘 → 已联系']);

        // 状态已经往后走了（已成交）时不改回「已联系」
        $quote->update(['status' => QuoteStatus::Won]);
        $this->post("/admin/quotes/{$quote->id}/reply", ['channel' => 'email', 'subject' => 'Thanks', 'body' => 'Thank you for your order.']);
        $this->assertSame(QuoteStatus::Won, $quote->fresh()->status);
    }

    public function test_a_failed_send_records_nothing_and_shows_the_reason(): void
    {
        config([
            'mail.default' => 'broken',
            'mail.mailers.broken' => ['transport' => 'broken', 'password' => 'sekret-pass-123'],
        ]);
        Mail::extend('broken', fn () => throw new RuntimeException('535 Authentication failed for user with password sekret-pass-123'));
        $inquiry = $this->inquiry();

        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'email', 'subject' => 'Typed subject line', 'body' => 'A long reply I do not want to lose.'])
            ->assertRedirect(route('admin.contact-messages.show', $inquiry).'#customer-reply')
            ->assertSessionHas('reply_error');

        $this->get("/admin/contact-messages/{$inquiry->id}")->assertOk()
            ->assertSee('发送失败，邮件没有发出，也没有记录。')
            ->assertSee('可以稍后再点「发送」')
            ->assertSee('535 Authentication failed')
            ->assertDontSee('sekret-pass-123')
            // 写好的主题和正文还在
            ->assertSee('Typed subject line')
            ->assertSee('A long reply I do not want to lose.');

        $inquiry->refresh();
        $this->assertSame(InquiryStatus::New, $inquiry->status);
        $this->assertNull($inquiry->first_responded_at);
        $this->assertNull($inquiry->last_activity_at);
        $this->assertSame(0, $inquiry->notes()->count());
    }

    public function test_a_store_name_ending_with_a_period_is_not_followed_by_a_second_one(): void
    {
        config(['app.name' => 'Acme LED Co., Ltd.']);
        $this->mailDelivers();
        $inquiry = $this->inquiry();

        // 内置模板「Thank you for contacting {store_name}. My name is …」
        $this->get("/admin/contact-messages/{$inquiry->id}")->assertOk()
            ->assertSee('Thank you for contacting Acme LED Co., Ltd. My name is Ada')
            ->assertDontSee('Ltd..');

        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'email', 'subject' => 'News from {store_name}', 'body' => "Greetings from {store_name}.\n\nWe ship worldwide."]);
        Mail::assertSent(CustomerReply::class, fn (CustomerReply $mail) => $mail->hasSubject('News from Acme LED Co., Ltd.')
            && $mail->body === "Greetings from Acme LED Co., Ltd.\n\nWe ship worldwide.");
    }

    public function test_without_a_mail_server_the_box_offers_the_manual_way(): void
    {
        // 测试环境的发信方式是 array：邮件发不出去
        Mail::fake();
        $inquiry = $this->inquiry();

        $this->get("/admin/contact-messages/{$inquiry->id}")->assertOk()
            ->assertSee('发信服务器还没配好，邮件发不出去。请联系技术人员；现在可以复制内容，用自己的邮箱回复')
            ->assertSee('复制内容')
            ->assertSee('用我的邮箱打开')
            ->assertSee('我已回复')
            ->assertDontSee('data-reply-send', false);

        // 直接提交「发送」也不会假装发出去
        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'email', 'subject' => 'Hello', 'body' => 'Hi Jane'])
            ->assertSessionHas('reply_error');
        Mail::assertNothingSent();
        $this->assertSame(0, $inquiry->notes()->count());

        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'external', 'subject' => 'Hello from my mailbox', 'body' => 'Hi Jane'])
            ->assertRedirect(route('admin.contact-messages.show', $inquiry).'#customer-reply')
            ->assertSessionHas('success', '已记下：你在系统外回复了 jane@example.com。');
        Mail::assertNothingSent();

        $inquiry->refresh();
        $this->assertSame(InquiryStatus::Following, $inquiry->status);
        $this->assertNotNull($inquiry->first_responded_at);
        $reply = $inquiry->notes()->where('type', FollowUpNote::TYPE_REPLY)->sole();
        $this->assertSame('external', $reply->meta['channel']);
        $this->assertSame('Hi Jane', $reply->body);
        $this->get("/admin/contact-messages/{$inquiry->id}")->assertSee('Ada 用其他方式回复了客户：Hello from my mailbox');
    }

    public function test_the_reply_needs_a_subject_and_a_body(): void
    {
        $this->mailDelivers();
        $inquiry = $this->inquiry();

        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'email', 'subject' => '', 'body' => ''])
            ->assertSessionHasErrors(['subject' => '邮件主题不能为空。', 'body' => '正文不能为空。']);
        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'fax', 'subject' => 'a', 'body' => 'b'])->assertSessionHasErrors('channel');
        Mail::assertNothingSent();
        $this->assertSame(0, $inquiry->notes()->count());
    }

    public function test_only_admins_who_can_edit_the_lead_see_the_reply_box(): void
    {
        $this->mailDelivers();
        $inquiry = $this->inquiry();
        $quote = $this->submittedQuote();
        $this->actingAs(Admin::factory()->withPermissions(['contact_messages.view', 'quotes.view'])->create(), 'admin');

        $this->get("/admin/contact-messages/{$inquiry->id}")->assertOk()->assertDontSee('data-customer-reply', false);
        $this->get("/admin/quotes/{$quote->id}")->assertOk()->assertDontSee('data-customer-reply', false);
        $this->post("/admin/contact-messages/{$inquiry->id}/reply", ['channel' => 'email', 'subject' => 'a', 'body' => 'b'])->assertForbidden();
        $this->post("/admin/quotes/{$quote->id}/reply", ['channel' => 'external', 'subject' => 'a', 'body' => 'b'])->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_quotes_without_contact_details_cannot_be_replied_to(): void
    {
        $this->mailDelivers();
        $quote = $this->submittedQuote();
        $quote->update(['status' => QuoteStatus::Generated, 'email' => null, 'submitted_at' => null]);

        $this->get("/admin/quotes/{$quote->id}")->assertOk()->assertDontSee('data-customer-reply', false);
        $this->post("/admin/quotes/{$quote->id}/reply", ['channel' => 'email', 'subject' => 'a', 'body' => 'b'])->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_inactive_templates_are_not_offered(): void
    {
        $this->mailDelivers();
        ReplyTemplate::query()->where('name', '跟进催问')->update(['is_active' => false]);

        $this->get('/admin/contact-messages/'.$this->inquiry()->id)->assertOk()
            ->assertSee('感谢询盘')
            ->assertDontSee('跟进催问');
    }

    public function test_replies_use_their_own_rate_limiter(): void
    {
        foreach (['admin.contact-messages.reply', 'admin.quotes.reply'] as $name) {
            $this->assertContains('throttle:customer-reply', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }
}
