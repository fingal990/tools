<?php

namespace Tests\Feature\Pages;

use App\Enums\AdminPermission;
use App\Enums\InquiryStatus;
use App\Enums\RolePreset;
use App\Http\Controllers\Storefront\ContactController;
use App\Mail\ContactMessageReceived;
use App\Mail\InquiryConfirmation;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 商品页「Inquiry Now」弹窗和页面底部的询盘表单：需求字段、附件、成功和错误显示在提交的表单里，顾客收到确认邮件。
 * contact.store 限流每 10 分钟 5 次（和其他限流路由共用计数），每个测试最多提交 5 次。
 */
class ProductInquiryFormTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        app(StoreSettings::class)->save(['contact_email' => 'sales@example.com', 'phone' => '+86 755 0000']);
        $this->product = Product::factory()->create(['name' => 'P3.91 Rental Cabinet']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(array $data = []): TestResponse
    {
        return $this->from(route('products.show', $this->product))->post(route('contact.store'), [
            'source' => 'product', 'product_id' => $this->product->id,
            'name' => 'Ana', 'email' => 'ana@example.com', 'message' => 'Please quote 24 cabinets.',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
            ...$data,
        ]);
    }

    public function test_the_page_has_an_inquiry_now_button_and_two_forms(): void
    {
        $this->get(route('products.show', $this->product))->assertOk()
            ->assertSee('Inquiry Now')
            ->assertSee("\$dispatch('open-inquiry')", false)
            ->assertSee('role="dialog"', false)
            ->assertSee('name="_form" value="modal"', false)
            ->assertSee('name="_form" value="inline"', false)
            ->assertSee('id="modal-inquiry-quantity"', false)
            ->assertSee('id="inquiry-quantity"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('Rental &amp; stage', false)
            ->assertSee('open: false', false);
    }

    public function test_requirements_are_saved_and_both_emails_are_sent(): void
    {
        $this->send([
            '_form' => 'modal', 'country' => 'DE', 'quantity' => '24 cabinets', 'screen_size' => '3 m x 2 m',
            'application' => 'Rental & stage', 'expected_lead_time' => 'Within 30 days',
        ])->assertRedirect(route('products.show', $this->product))->assertSessionHas('inquiry_form', 'modal');

        $message = ContactMessage::query()->sole();
        $this->assertSame(['24 cabinets', '3 m x 2 m', 'Rental & stage', 'Within 30 days', 'DE'], [$message->quantity, $message->screen_size, $message->application, $message->expected_lead_time, $message->country]);
        $this->assertSame(InquiryStatus::New, $message->status);

        Mail::assertQueued(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('sales@example.com'));
        Mail::assertQueued(InquiryConfirmation::class, function (InquiryConfirmation $mail) {
            $html = $mail->render();

            return $mail->hasTo('ana@example.com') && $mail->hasReplyTo('sales@example.com')
                && $mail->envelope()->subject === 'We received your inquiry about P3.91 Rental Cabinet'
                && str_contains($html, '24 cabinets') && str_contains($html, 'Rental &amp; stage') && str_contains($html, '+86 755 0000');
        });
        $this->assertStringContainsString('需求数量', (new ContactMessageReceived($message))->render());

        // 回到商品页：弹窗自动打开，成功提示在弹窗里
        $this->get(route('products.show', $this->product))->assertSee('open: true', false)->assertSee('A copy has been sent to your email.');
    }

    public function test_errors_reopen_the_form_that_was_used(): void
    {
        // 注意：assertSessionHasErrors 会让下一个请求读不到错误（JSON 会话序列化），所以先看页面，最后再断言错误内容
        $this->send(['_form' => 'modal', 'email' => 'bad'])->assertRedirect(route('products.show', $this->product));
        $this->get(route('products.show', $this->product))->assertSee('open: true', false)->assertSee('id="modal-inquiry-email-error"', false)->assertDontSee('id="inquiry-email-error"', false);

        $this->send(['email' => 'bad'])->assertRedirect(route('products.show', $this->product).'#product-inquiry');
        $this->get(route('products.show', $this->product))->assertSee('open: false', false)->assertSee('id="inquiry-email-error"', false)->assertDontSee('id="modal-inquiry-email-error"', false);

        $this->send(['_form' => 'modal', 'email' => 'bad', 'application' => 'Spaceship', 'country' => 'XX'])
            ->assertSessionHasErrorsIn('inquiry', ['email', 'application' => 'Please choose an application from the list.', 'country' => 'Please choose a country from the list.']);
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_other_forms_ignore_the_product_fields(): void
    {
        $this->post(route('contact.store'), [
            'source' => 'widget', 'name' => 'Wil', 'email' => 'wil@example.com', 'message' => 'Do you have stock?',
            'quantity' => '100', 'application' => 'Spaceship', 'attachments' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ])->assertSessionHasNoErrors()->assertSessionHas('widget_sent');

        $message = ContactMessage::query()->sole();
        $this->assertNull($message->quantity);
        $this->assertNull($message->application);
        $this->assertSame(0, $message->attachments()->count());
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_attachments_are_stored_privately_and_downloaded_in_the_admin(): void
    {
        $this->send(['attachments' => [
            UploadedFile::fake()->create('site plan.pdf', 300, 'application/pdf'),
            UploadedFile::fake()->image('wall.jpg', 800, 600),
        ]])->assertSessionHasNoErrors();

        $message = ContactMessage::query()->sole();
        [$pdf, $photo] = $message->attachments->all();
        $this->assertSame(['site plan.pdf', 'wall.jpg'], [$pdf->original_name, $photo->original_name]);
        $this->assertStringStartsWith("inquiries/{$message->id}/", $pdf->path);
        $this->assertStringEndsWith('.pdf', $pdf->path);
        Storage::disk('local')->assertExists([$pdf->path, $photo->path]);
        $this->assertTrue($photo->isImage());

        Mail::assertQueued(InquiryConfirmation::class, fn (InquiryConfirmation $mail) => str_contains($mail->render(), 'site plan.pdf'));

        // 后台下载（需要查看询盘的权限）
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get("/admin/contact-messages/{$message->id}")->assertOk()->assertSee('site plan.pdf')->assertSee(route('admin.contact-messages.attachment', [$message, $pdf]), false);
        $this->get(route('admin.contact-messages.attachment', [$message, $pdf]))->assertOk()->assertDownload('site plan.pdf');

        $other = ContactMessage::factory()->create();
        $this->get(route('admin.contact-messages.attachment', [$other, $pdf]))->assertNotFound();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get(route('admin.contact-messages.attachment', [$message, $pdf]))->assertForbidden();

        // 删除询盘时一起删除文件
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->post('/admin/contact-messages/bulk-destroy', ['ids' => [$message->id]]);
        Storage::disk('local')->assertMissing([$pdf->path, $photo->path]);
        Storage::disk('local')->assertDirectoryEmpty('inquiries');
    }

    public function test_attachments_are_validated(): void
    {
        $this->send(['attachments' => [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')]])
            ->assertSessionHasErrorsIn('inquiry', ['attachments.0' => 'Attach PDF, JPG or PNG files only.']);

        $this->send(['attachments' => [UploadedFile::fake()->create('huge.pdf', 6 * 1024, 'application/pdf')]])
            ->assertSessionHasErrorsIn('inquiry', ['attachments.0' => 'Each file can be at most 5 MB.']);

        $this->send(['attachments' => array_map(fn ($i) => UploadedFile::fake()->create("p{$i}.pdf", 10, 'application/pdf'), range(1, 4))])
            ->assertSessionHasErrorsIn('inquiry', ['attachments' => 'You can attach at most 3 files.']);

        // 机器人提交：看起来成功，但不保存也不存文件
        $this->send(['website' => 'spam', 'attachments' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHas('contact_sent');

        $this->assertSame(0, ContactMessage::query()->count());
        Storage::disk('local')->assertDirectoryEmpty('/');
        Mail::assertNothingQueued();
    }

    public function test_the_customer_gets_at_most_three_confirmations_a_day(): void
    {
        foreach (range(1, 4) as $i) {
            $this->send(['message' => "Inquiry number {$i} about cabinets."])->assertSessionHasNoErrors();
        }

        $this->assertSame(4, ContactMessage::query()->count());
        Mail::assertQueued(ContactMessageReceived::class, 4);
        Mail::assertQueued(InquiryConfirmation::class, ContactController::CONFIRMATIONS_PER_DAY);
    }

    public function test_a_post_larger_than_the_server_limit_returns_to_the_form(): void
    {
        $url = route('products.show', $this->product);

        $this->withServerVariables(['CONTENT_LENGTH' => (string) (1024 * 1024 * 1024 * 4)])
            ->withHeader('referer', $url)
            ->post(route('contact.store'))
            ->assertRedirect($url.'?inquiry_error=too_large#product-inquiry');

        $this->get($url.'?inquiry_error=too_large')->assertSee('The attached files were too large and your inquiry was not sent.');

        // 别的网站的 Referer 不跳回去
        $this->withServerVariables(['CONTENT_LENGTH' => (string) (1024 * 1024 * 1024 * 4)])
            ->withHeader('referer', 'https://evil.example/x')
            ->post(route('contact.store'))
            ->assertRedirect(url('/').'?inquiry_error=too_large#product-inquiry');
    }

    public function test_the_product_edit_page_shows_its_inquiries(): void
    {
        ContactMessage::factory()->product($this->product)->count(2)->create();
        ContactMessage::factory()->product($this->product)->status(InquiryStatus::Won)->create(['name' => 'Winning Wanda', 'quantity' => '60 cabinets']);
        ContactMessage::factory()->create(['name' => 'Other Otto']);

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get("/admin/products/{$this->product->id}/edit")->assertOk()
            ->assertSee('id="product-inquiries"', false)
            ->assertSee('Winning Wanda')->assertSee('60 cabinets')->assertDontSee('Other Otto')
            ->assertSee(route('admin.contact-messages.index', ['product' => $this->product->id]), false)
            ->assertViewHas('inquiries', fn (array $i) => $i['total'] === 3 && count($i['counts']) === 2);

        // 商品编辑角色看不到询盘
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get("/admin/products/{$this->product->id}/edit")->assertOk()->assertDontSee('id="product-inquiries"', false)->assertViewHas('inquiries', null);

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ProductsView, AdminPermission::ContactMessagesView])->create(), 'admin');
        $this->get("/admin/products/{$this->product->id}/edit")->assertOk()->assertSee('id="product-inquiries"', false);
    }
}
