<?php

namespace Tests\Feature\Admin;

use App\Mail\BankTransferOrderAlert;
use App\Mail\BankTransferReminder;
use App\Mail\BankTransferReminderAlert;
use App\Mail\ContactMessageReceived;
use App\Mail\InquiryConfirmation;
use App\Mail\NewOrderAlert;
use App\Mail\OrderExpiredAlert;
use App\Mail\QuoteInquiryReceived;
use App\Models\Admin;
use App\Models\Quote;
use App\Payments\BankTransferGateway;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 店铺设置 → 邮件与安全 → 邮件通知：线索通知邮箱和订单通知邮箱都可以填几个，每个邮箱都收到通知。
 */
class NotificationEmailsTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['shop.order_notification_email' => null, 'payments.fake' => true]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function saveSettings(array $fields): TestResponse
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $response = $this->put('/admin/store-settings', ['_tab' => 'mail', 'low_stock_threshold' => 5, ...$fields]);
        app()->setLocale('en');

        return $response;
    }

    private function sendInquiry(): TestResponse
    {
        return $this->post(route('contact.store'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'message' => 'Please quote 40 cabinets.',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ]);
    }

    /**
     * Every queued mail of this class has exactly one recipient, and together they are $addresses.
     *
     * @param  class-string  $mailable
     * @param  list<string>  $addresses
     */
    private function assertQueuedToEach(string $mailable, array $addresses): void
    {
        $queued = Mail::queued($mailable);
        $this->assertTrue($queued->every(fn ($mail) => count($mail->to) === 1), "{$mailable}: one mail per address");
        $this->assertEqualsCanonicalizing($addresses, $queued->map(fn ($mail) => $mail->to[0]['address'])->values()->all(), $mailable);
    }

    public function test_several_addresses_are_saved_one_per_line(): void
    {
        $this->saveSettings([
            'lead_notification_emails' => " sales@shop.example, anna@shop.example\r\n\r\nbo@shop.example; SALES@shop.example ",
            'order_notification_email' => 'orders@shop.example，boss@shop.example',
        ])->assertRedirect('/admin/store-settings?tab=mail')->assertSessionHasNoErrors();

        Cache::flush();
        $this->assertSame("sales@shop.example\nanna@shop.example\nbo@shop.example", (new StoreSettings)->get('lead_notification_emails'));
        $this->assertSame("orders@shop.example\nboss@shop.example", (new StoreSettings)->get('order_notification_email'));

        $this->get('/admin/store-settings?tab=mail')
            ->assertOk()
            ->assertSee('线索通知邮箱（新询盘、新报价询盘）')
            ->assertSee('订单通知邮箱（新转账订单、已付款订单、到期提醒）')
            ->assertSee('每行一个')
            ->assertSee('<textarea', false)
            ->assertSee("sales@shop.example\nanna@shop.example\nbo@shop.example", false)
            ->assertSee('显示在前台页脚、联系页和报价单 PDF 上；线索通知邮箱没填时，新询盘也发到这里');
    }

    public function test_a_bad_address_is_rejected_with_a_chinese_message_naming_it(): void
    {
        $this->saveSettings(['lead_notification_emails' => "sales@shop.example\nsales.shop.example, also bad"])
            ->assertSessionHasErrors(['lead_notification_emails' => '线索通知邮箱里的「sales.shop.example」不是有效的邮箱地址。']);

        $this->saveSettings(['order_notification_email' => 'orders@shop.example; @shop.example'])
            ->assertSessionHasErrors(['order_notification_email' => '订单通知邮箱里的「@shop.example」不是有效的邮箱地址。']);

        $this->assertNull(app(StoreSettings::class)->get('lead_notification_emails'));
        $this->assertNull(app(StoreSettings::class)->get('order_notification_email'));
    }

    public function test_at_most_ten_addresses(): void
    {
        $addresses = fn (int $count) => implode("\n", array_map(fn ($i) => "staff{$i}@shop.example", range(1, $count)));

        $this->saveSettings(['order_notification_email' => $addresses(11)])
            ->assertSessionHasErrors(['order_notification_email' => '订单通知邮箱最多填 10 个邮箱。']);

        $this->saveSettings(['order_notification_email' => $addresses(10)])->assertSessionHasNoErrors();
        $this->assertSame($addresses(10), app(StoreSettings::class)->get('order_notification_email'));
    }

    public function test_new_inquiries_go_to_every_lead_address(): void
    {
        app(StoreSettings::class)->save([
            'lead_notification_emails' => "sales@shop.example\nanna@shop.example",
            'contact_email' => 'hello@shop.example',
            'order_notification_email' => 'orders@shop.example',
        ]);

        $this->sendInquiry()->assertRedirect();

        $this->assertQueuedToEach(ContactMessageReceived::class, ['sales@shop.example', 'anna@shop.example']);
        Mail::assertQueued(InquiryConfirmation::class, fn ($mail) => $mail->hasTo('ana@example.com') && $mail->hasReplyTo('hello@shop.example'));
    }

    public function test_quote_inquiries_go_to_every_lead_address(): void
    {
        app(StoreSettings::class)->save(['lead_notification_emails' => 'sales@shop.example, anna@shop.example', 'contact_email' => 'hello@shop.example']);
        $quote = Quote::query()->create([
            'token' => Str::random(40), 'number' => 'Q-20270101-0001', 'status' => 'generated',
            'summary' => ['product_name' => 'P4.81'], 'items' => [], 'total' => 100, 'currency' => 'USD',
        ]);

        $this->post(route('quotes.inquiry', $quote), [
            'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'country' => 'ES',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ])->assertRedirect();

        $this->assertQueuedToEach(QuoteInquiryReceived::class, ['sales@shop.example', 'anna@shop.example']);
    }

    public function test_lead_notifications_fall_back_to_the_contact_email_then_the_order_addresses(): void
    {
        app(StoreSettings::class)->save(['lead_notification_emails' => null, 'contact_email' => 'hello@shop.example', 'order_notification_email' => 'orders@shop.example']);
        $this->sendInquiry();
        $this->assertQueuedToEach(ContactMessageReceived::class, ['hello@shop.example']);

        Mail::fake();
        Cache::flush();
        app(StoreSettings::class)->save(['contact_email' => null, 'order_notification_email' => 'orders@shop.example, boss@shop.example']);
        $this->sendInquiry();
        $this->assertQueuedToEach(ContactMessageReceived::class, ['orders@shop.example', 'boss@shop.example']);
        // 顾客回复确认邮件时回到第一个订单通知邮箱
        Mail::assertQueued(InquiryConfirmation::class, fn ($mail) => $mail->hasReplyTo('orders@shop.example'));
    }

    public function test_order_mails_go_to_every_order_address(): void
    {
        app(StoreSettings::class)->save([
            'order_notification_email' => "orders@shop.example\nboss@shop.example",
            'lead_notification_emails' => 'sales@shop.example',
            'quote_bank_info' => "Beneficiary: Bright LED Ltd\nSWIFT/BIC Code: CHASHKHH",
        ]);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
        $staff = ['orders@shop.example', 'boss@shop.example'];

        $paid = $this->placeTestOrder();
        app(OrderService::class)->markPaid($paid, 'fake', 'test-1', $paid->total, 'USD');
        $this->assertQueuedToEach(NewOrderAlert::class, $staff);

        $transfer = $this->placeTestOrder(gateway: 'bank_transfer');
        app(BankTransferGateway::class)->start($transfer);
        $this->assertQueuedToEach(BankTransferOrderAlert::class, $staff);

        $this->travel(6)->days();
        $this->travel(1)->hours();
        app(OrderService::class)->sendPaymentReminders();
        $this->assertQueuedToEach(BankTransferReminderAlert::class, $staff);
        // 没有联系邮箱时，顾客回复付款提醒回到第一个订单通知邮箱
        Mail::assertQueued(BankTransferReminder::class, fn ($mail) => $mail->hasReplyTo('orders@shop.example'));

        $this->travel(1)->days();
        app(OrderService::class)->expireUnpaid();
        $this->assertQueuedToEach(OrderExpiredAlert::class, $staff);
    }

    public function test_a_server_configured_order_address_list_is_used_when_the_setting_is_empty(): void
    {
        config(['shop.order_notification_email' => 'orders@shop.example;boss@shop.example']);

        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'test-1', $order->total, 'USD');

        $this->assertQueuedToEach(NewOrderAlert::class, ['orders@shop.example', 'boss@shop.example']);
    }
}
