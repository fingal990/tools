<?php

namespace Tests\Feature\Pages;

use App\Enums\InquiryStatus;
use App\Mail\ContactMessageReceived;
use App\Mail\InquiryConfirmation;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->page = Page::factory()->contact()->create();
        app(StoreSettings::class)->save(['contact_email' => 'help@example.com', 'phone' => '+1 555 0100', 'address' => '1 Light Street']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function send(array $overrides = []): TestResponse
    {
        return $this->from(route('pages.show', $this->page))->post('/contact', [
            'name' => 'Jane Buyer',
            'email' => 'jane@example.com',
            'order_number' => '100123',
            'message' => 'Where is my parcel? It has been two weeks.',
            '_t' => Crypt::encryptString((string) now()->subSeconds(10)->timestamp),
            'website' => '',
            ...$overrides,
        ]);
    }

    public function test_the_contact_page_shows_the_form_and_store_details(): void
    {
        $this->get(route('pages.show', $this->page))
            ->assertOk()
            ->assertSee('Send us a message')
            ->assertSee('action="'.route('contact.store').'"', false)
            ->assertSee('name="website"', false)
            ->assertSee('help@example.com')
            ->assertSee('+1 555 0100')
            ->assertSee('1 Light Street');

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN'])->get(route('pages.show', $this->page))->assertSee('给我们留言')->assertSee('发送留言');

        $other = Page::factory()->create();
        $this->get(route('pages.show', $other))->assertOk()->assertDontSee('Send us a message');
    }

    public function test_a_message_is_saved_and_emailed(): void
    {
        $this->send()
            ->assertRedirect(route('pages.show', $this->page).'#contact-form')
            ->assertSessionHas('contact_sent', "Thanks, we've received your message and will reply soon.");

        $message = ContactMessage::query()->sole();
        $this->assertSame('Jane Buyer', $message->name);
        $this->assertSame('100123', $message->order_number);
        $this->assertSame(InquiryStatus::New, $message->status);
        $this->assertNotNull($message->ip);

        Mail::assertQueued(ContactMessageReceived::class, fn (ContactMessageReceived $mail) => $mail->hasTo('help@example.com')
            && $mail->hasReplyTo('jane@example.com')
            && $mail->contactMessage->is($message));

        // 跳回联系页时显示一次，之后不再显示
        $this->get(route('pages.show', $this->page))->assertSee('role="status"', false);
        $this->get(route('pages.show', $this->page))->assertDontSee('role="status" class="mt-5', false);
    }

    public function test_the_email_content(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Jane', 'message' => "Line one\nLine <two>", 'order_number' => 'A-1']);

        $html = (new ContactMessageReceived($message))->render();

        $this->assertStringContainsString('新的客户留言', $html);
        $this->assertStringContainsString('Line one<br>', $html);
        $this->assertStringNotContainsString('**', $html);
        $this->assertStringContainsString('Line &lt;two&gt;', $html);
        $this->assertStringContainsString('A-1', $html);
    }

    public function test_validation_errors(): void
    {
        $this->send(['name' => '', 'email' => 'not-an-email', 'message' => 'short'])
            ->assertRedirect(route('pages.show', $this->page).'#contact-form')
            ->assertSessionHasErrors(['name', 'email', 'message']);

        $this->enableChineseStorefront()->withSession(['locale' => 'zh_CN']);
        $this->send(['message' => ''])->assertSessionHasErrors(['message' => '请填写留言内容。']);

        $this->assertSame(0, ContactMessage::query()->count());
        Mail::assertNothingQueued();
    }

    public function test_bots_get_a_success_message_but_nothing_is_saved(): void
    {
        $this->send(['website' => 'http://spam.example'])->assertSessionHas('contact_sent');
        $this->send(['_t' => Crypt::encryptString((string) now()->timestamp)])->assertSessionHas('contact_sent');
        $this->send(['_t' => 'tampered'])->assertSessionHas('contact_sent');

        $this->assertSame(0, ContactMessage::query()->count());
        Mail::assertNothingQueued();
    }

    public function test_submissions_are_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->send()->assertRedirect();
        }

        $this->send()->assertStatus(429);
        $this->assertSame(5, ContactMessage::query()->count());
    }

    public function test_the_recipient_falls_back_to_the_order_notification_email(): void
    {
        app(StoreSettings::class)->save(['contact_email' => null, 'order_notification_email' => 'orders@example.com']);

        $this->send();

        Mail::assertQueued(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('orders@example.com'));
    }

    public function test_without_a_store_email_only_the_customer_confirmation_is_sent(): void
    {
        app(StoreSettings::class)->save(['contact_email' => null, 'order_notification_email' => null]);
        config(['shop.order_notification_email' => null]);

        $this->send()->assertSessionHas('contact_sent');

        $this->assertSame(1, ContactMessage::query()->count());
        Mail::assertNotQueued(ContactMessageReceived::class);
        Mail::assertQueued(InquiryConfirmation::class, fn (InquiryConfirmation $mail) => $mail->hasTo('jane@example.com'));
    }
}
