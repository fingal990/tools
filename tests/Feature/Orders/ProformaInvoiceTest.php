<?php

namespace Tests\Feature\Orders;

use App\Enums\RolePreset;
use App\Mail\CustomerReply;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Payments\PaymentSettings;
use App\Services\Orders\ProformaPdf;
use App\Services\OrderService;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 形式发票（PI）：英文 PDF，编号 PI-订单号，版式照报价单 PDF；订单详情页「下载 PI」「发给客户」。
 */
class ProformaInvoiceTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(StoreSettings::class)->save([
            'store_name' => 'Bright LED',
            'company_legal_name' => 'Shenzhen Bright LED Technology Co., Ltd.',
            'company_tax_id' => '91440300MA5F000001',
            'address' => "Building 5, Bao'an District\nShenzhen, China",
            'phone' => '+86 755 1234 5678',
            'contact_email' => 'sales@bright-led.example',
            'quote_price_term' => 'FOB Shenzhen',
            'quote_payment_term' => '30% T/T deposit, balance before shipment.',
            'quote_lead_time' => '15 working days after the deposit.',
            'quote_warranty' => '2 years',
            'quote_validity_days' => '15',
            'quote_bank_info' => "Account Name: Bright LED Technology Co., Ltd.\nSWIFT/BIC Code: HSBCHKHH",
        ]);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
        $this->admin = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Ada', 'email' => 'ada@bright-led.example']);
        $this->actingAs($this->admin, 'admin');
    }

    /**
     * $45.00 bank transfer order (2 × $20.00 + $5.00 shipping) with a $13.50 (30%) deposit.
     */
    private function depositOrder(): Order
    {
        $product = Product::factory()->create(['name' => 'Rental Cabinet P3.91', 'sku' => 'RC-P391-500', 'price' => 2000, 'quantity' => 10, 'weight' => 500]);
        $order = $this->placeTestOrder(product: $product, gateway: 'bank_transfer');
        $order->update(['deposit_amount' => 1350, 'payment_terms' => '30% deposit by T/T, balance before shipment.']);
        $order->items()->first()->update(['note' => 'Included in display price']);

        return $order->fresh();
    }

    private function mailDelivers(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::fake();
    }

    public function test_the_pi_shows_the_seller_the_lines_the_deposit_and_the_bank_details(): void
    {
        $order = $this->depositOrder();
        app(OrderService::class)->recordManualPayment($order, 1350, now(), 'HSBC-1', null, $this->admin);
        // 后台请求把语言换成了中文；PI 还是英文
        app()->setLocale('zh_CN');

        $html = app(ProformaPdf::class)->html($order->fresh());

        $this->assertStringContainsString('<html lang="en">', $html);
        $this->assertStringContainsString('PROFORMA INVOICE', $html);
        $this->assertStringContainsString("PI-{$order->number}", $html);
        foreach ([
            'Shenzhen Bright LED Technology Co., Ltd.',
            'VAT / Tax ID: 91440300MA5F000001',
            'Building 5, Bao&#039;an District, Shenzhen, China',
            '+86 755 1234 5678',
            'sales@bright-led.example',
            // 买方和收货地址
            'guest@example.com',
            'Jane Doe',
            '1 Market St',
            // 明细
            'Rental Cabinet P3.91',
            'RC-P391-500',
            'Included in display price',
            '40.00',
            // 金额
            'Subtotal',
            'Shipping',
            '5.00',
            'Total',
            '45.00',
            'Deposit (30%)',
            '13.50',
            'Balance',
            '31.50',
            'Amount received',
            // 条款和银行
            'Price term: FOB Shenzhen',
            'Payment term: 30% deposit by T/T, balance before shipment.',
            'Lead time: 15 working days after the deposit.',
            'Warranty: 2 years',
            'SWIFT/BIC Code',
            'HSBCHKHH',
            // 和订单邮件一样，转账附言写订单号
            "Please write order #{$order->number} in the transfer reference.",
        ] as $text) {
            $this->assertStringContainsString($text, $html, "PI is missing: {$text}");
        }
        // 汉字、中文标点和全角符号。不用 \p{Han}：较新的 PCRE2 按 Script_Extensions 匹配，连「·」也算进去
        $this->assertDoesNotMatchRegularExpression('/[\x{4e00}-\x{9fff}\x{3000}-\x{303f}\x{ff00}-\x{ffef}]/u', strip_tags($html), 'The PI is English only.');
        $this->assertSame("PI-{$order->number}.pdf", app(ProformaPdf::class)->filename($order));
    }

    public function test_a_checkout_order_without_a_deposit_shows_the_total_and_what_is_left(): void
    {
        app(StoreSettings::class)->save(['company_legal_name' => '', 'company_tax_id' => '']);
        $order = $this->placeTestOrder(gateway: 'bank_transfer');

        $html = app(ProformaPdf::class)->html($order);

        $this->assertStringNotContainsString('Deposit (', $html);
        $this->assertStringContainsString('Amount received', $html);
        $this->assertStringContainsString('Balance due', $html);
        // 没填公司全称：用店铺名称；没填税号：不印这一行
        $this->assertStringContainsString('Bright LED', $html);
        $this->assertStringNotContainsString('Tax ID', $html);
        // 网站结账的订单：付款条款用报价单设置里的
        $this->assertStringContainsString('Payment term: 30% T/T deposit, balance before shipment.', $html);
    }

    public function test_the_order_page_downloads_the_pi(): void
    {
        $order = $this->depositOrder();

        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('形式发票（PI）')
            ->assertSee('下载 PI')
            ->assertSee(route('admin.orders.proforma', $order), false);

        $response = $this->get("/admin/orders/{$order->id}/proforma")->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame("attachment; filename=\"PI-{$order->number}.pdf\"", $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_sending_the_pi_attaches_it_and_records_it_in_the_history(): void
    {
        $this->mailDelivers();
        $order = $this->depositOrder();
        $page = "/admin/orders/{$order->id}";

        $this->get($page)
            ->assertOk()
            ->assertSee('data-proforma-send', false)
            ->assertSee("Proforma invoice PI-{$order->number} from Bright LED")
            ->assertSee('Dear Jane Doe,')
            ->assertSee('deposit of $13.50', false)
            ->assertSee("Please write order #{$order->number} in the transfer reference.")
            ->assertDontSee('发信服务器还没配好');

        $this->post("{$page}/proforma/send", [
            'subject' => "Proforma invoice PI-{$order->number}",
            'body' => "Dear Jane,\n\nPlease find our proforma invoice attached.\n\nBest regards,",
        ])->assertRedirect($page.'#proforma')
            ->assertSessionHas('success', "形式发票 PI-{$order->number} 已发给 guest@example.com。");

        Mail::assertSent(CustomerReply::class, function (CustomerReply $mail) use ($order): bool {
            $mail->assertSeeInText('Please find our proforma invoice attached.');

            return $mail->hasTo('guest@example.com')
                && $mail->hasReplyTo('ada@bright-led.example', 'Ada')
                && $mail->hasSubject("Proforma invoice PI-{$order->number}")
                && $mail->file?->as === "PI-{$order->number}.pdf"
                && $mail->file->mime === 'application/pdf';
        });

        $entry = $order->history()->get()->last();
        $this->assertSame("Proforma invoice PI-{$order->number} sent to guest@example.com.", $entry->note);
        $this->assertSame($this->admin->id, $entry->admin_id);
        $this->assertSame($order->status, $entry->to_status);
        $this->assertSame($order->status, $entry->from_status);
    }

    public function test_a_failed_send_records_nothing_and_shows_the_reason(): void
    {
        config([
            'mail.default' => 'broken',
            'mail.mailers.broken' => ['transport' => 'broken'],
        ]);
        Mail::extend('broken', fn () => throw new RuntimeException('Connection could not be established with host smtp.example.com'));
        $order = $this->depositOrder();
        $page = "/admin/orders/{$order->id}";
        $before = $order->history()->count();

        $this->post("{$page}/proforma/send", ['subject' => 'Typed PI subject', 'body' => 'Typed PI body.'])
            ->assertRedirect($page.'#proforma')
            ->assertSessionHas('proforma_error');

        $this->get($page)
            ->assertOk()
            ->assertSee('发送失败，形式发票没有发出，也没有记录。')
            ->assertSee('Connection could not be established')
            ->assertSee('Typed PI subject')
            ->assertSee('Typed PI body.');
        $this->assertSame($before, $order->history()->count());
    }

    public function test_without_a_mail_server_the_pi_can_only_be_downloaded(): void
    {
        Mail::fake();
        $order = $this->depositOrder();
        $page = "/admin/orders/{$order->id}";
        $before = $order->history()->count();

        $this->get($page)
            ->assertOk()
            ->assertSee('下载 PI')
            ->assertSee('发信服务器还没配好，邮件发不出去。请联系技术人员；现在可以下载 PI，用自己的邮箱发给客户。')
            ->assertDontSee('data-proforma-send', false);

        $this->post("{$page}/proforma/send", ['subject' => 'PI', 'body' => 'PI attached.'])
            ->assertRedirect($page.'#proforma')
            ->assertSessionHas('proforma_error');
        Mail::assertNothingSent();
        $this->assertSame($before, $order->history()->count());
    }

    public function test_sending_needs_the_create_order_permission_and_downloading_needs_order_access(): void
    {
        $this->mailDelivers();
        $order = $this->depositOrder();

        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('下载 PI')
            ->assertDontSee('data-proforma-send', false);
        $this->get("/admin/orders/{$order->id}/proforma")->assertOk();
        $this->post("/admin/orders/{$order->id}/proforma/send", ['subject' => 'PI', 'body' => 'PI attached.'])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get("/admin/orders/{$order->id}/proforma")->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_the_company_details_are_saved_in_the_quote_tab(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Owner)->create(), 'admin');

        $this->get('/admin/store-settings?tab=quote')
            ->assertOk()
            ->assertSee('公司信息（形式发票）')
            ->assertSee('name="company_legal_name"', false)
            ->assertSee('name="company_tax_id"', false);

        $this->put('/admin/store-settings', ['low_stock_threshold' => 5, 'company_legal_name' => str_repeat('x', 256)])
            ->assertSessionHasErrors(['company_legal_name' => '公司全称（英文）不能超过 255 个字符。']);

        $this->put('/admin/store-settings', ['low_stock_threshold' => 5, 'company_legal_name' => 'Shenzhen Acme LED Co., Ltd.', 'company_tax_id' => 'VAT-123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Shenzhen Acme LED Co., Ltd.', app(StoreSettings::class)->get('company_legal_name'));
        $this->assertSame('VAT-123', app(StoreSettings::class)->get('company_tax_id'));
    }
}
