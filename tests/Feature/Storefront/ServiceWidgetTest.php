<?php

namespace Tests\Feature\Storefront;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class ServiceWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_configured_buttons_are_shown(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('serviceWidget', false)
            ->assertSee('Email us')
            ->assertDontSee('wa.me', false)
            ->assertDontSee('WeChat ID')
            ->assertDontSee('Live chat');

        app(StoreSettings::class)->save([
            'whatsapp_number' => '+86 133-0246 3931',
            'whatsapp_greeting' => 'Hi there',
            'wechat_id' => 'bestar_led',
            'chat_provider' => 'tawk',
            'chat_property_id' => '5f1a2b3c4d5e6f7a8b9c0d1e',
            'chat_widget_id' => '1h2ab3cd4',
        ]);

        $product = Product::factory()->create(['name' => 'P3.91 Cabinet']);

        $this->get(route('products.show', $product))
            ->assertSee('https://wa.me/8613302463931?text=Hi%20there%20Product%3A%20P3.91%20Cabinet', false)
            ->assertSee('bestar_led')
            ->assertSee('Live chat')
            ->assertSee('5f1a2b3c4d5e6f7a8b9c0d1e', false)
            // The chat script is not on the page until the visitor clicks.
            ->assertDontSee('<script src="https://embed.tawk.to', false);
    }

    public function test_the_email_form_saves_a_widget_inquiry(): void
    {
        $product = Product::factory()->create();

        $this->from(route('products.show', $product))->post(route('contact.store'), [
            'source' => 'widget', 'product_id' => $product->id,
            'name' => 'Lee', 'email' => 'lee@example.com', 'message' => 'Do you ship to Brazil?',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
        ])->assertRedirect(route('products.show', $product))->assertSessionHas('widget_sent');

        $message = ContactMessage::query()->sole();
        $this->assertSame('widget', $message->source);
        $this->assertSame($product->id, $message->product_id);

        $this->get(route('products.show', $product))->assertSee('emailOpen: true', false);
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Owner)->create(), 'admin');

        $this->get('/admin/store-settings')->assertOk()->assertSee('在线客服')->assertSee('在线报价单')->assertSee('首页 SEO');

        $this->put('/admin/store-settings', [
            'low_stock_threshold' => 5,
            'whatsapp_number' => 'call me',
            'wechat_id' => '<script>',
            'chat_provider' => 'tawk',
            'chat_property_id' => '<script src=x>',
            'quote_rounding' => 'sideways',
        ])->assertSessionHasErrors(['whatsapp_number', 'wechat_id', 'chat_property_id', 'quote_rounding']);

        $this->put('/admin/store-settings', ['low_stock_threshold' => 5, 'chat_provider' => 'crisp'])->assertSessionHasErrors('chat_property_id');

        $this->put('/admin/store-settings', [
            'low_stock_threshold' => 5,
            'chat_provider' => 'crisp',
            'chat_property_id' => '1a2b3c4d-1234-5678-9abc-1234567890ab',
            'whatsapp_number' => '+34 600 111 222',
            'quote_rounding' => 'up',
            'quote_bank_info' => "SWIFT/BIC Code: CHASHKHH\n\nAccount: 123",
        ])->assertSessionHasNoErrors();

        $settings = app(StoreSettings::class);
        $this->assertSame('crisp', $settings->get('chat_provider'));
        $this->assertTrue($settings->quoteRoundsUp());
        $this->assertSame([['label' => 'SWIFT/BIC Code', 'value' => 'CHASHKHH'], ['label' => 'Account', 'value' => '123']], $settings->bankInfo());
    }
}
