<?php

namespace Tests\Feature\Pages;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Mail\ContactMessageReceived;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Product;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 商品页询盘和悬浮客服邮件询盘写入「客户留言与询盘」，后台可按来源筛选和导出。
 */
class InquiryTest extends TestCase
{
    use RefreshDatabase;

    private function send(array $data): TestResponse
    {
        return $this->post(route('contact.store'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'message' => 'Please quote 40 cabinets.',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
            ...$data,
        ]);
    }

    public function test_product_page_inquiry_is_saved_with_the_product(): void
    {
        Mail::fake();
        app(StoreSettings::class)->save(['contact_email' => 'sales@example.com']);
        $product = Product::factory()->create(['name' => 'P2.6 Cabinet']);

        $this->get(route('products.show', $product))->assertOk()->assertSee('id="product-inquiry"', false)->assertSee('name="source" value="product"', false);

        $this->from(route('products.show', $product))
            ->send(['source' => 'product', 'product_id' => $product->id, 'company' => 'Stage Pro', 'phone' => '+34 600', 'country' => 'ES'])
            ->assertRedirect(route('products.show', $product).'#product-inquiry');

        $message = ContactMessage::query()->sole();
        $this->assertSame('product', $message->source);
        $this->assertTrue($message->product->is($product));
        $this->assertSame('Stage Pro', $message->company);
        $this->assertSame('ES', $message->country);

        Mail::assertQueued(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('sales@example.com') && $mail->envelope()->subject === '新的商品询盘：Ana');
        $this->assertStringContainsString('P2.6 Cabinet', (new ContactMessageReceived($message))->render());
    }

    public function test_inquiry_errors_stay_in_their_own_form(): void
    {
        $product = Product::factory()->create();

        $this->from(route('products.show', $product))
            ->send(['source' => 'product', 'product_id' => $product->id, 'email' => 'bad'])
            ->assertSessionHasErrorsIn('inquiry', 'email')
            ->assertRedirect(route('products.show', $product).'#product-inquiry');

        $this->send(['source' => 'widget', 'message' => 'short'])->assertSessionHasErrorsIn('widget', 'message');
        $this->send(['source' => 'product', 'product_id' => Product::factory()->inactive()->create()->id])->assertSessionHasErrorsIn('inquiry', 'product_id');
        $this->send(['source' => 'nonsense'])->assertSessionHasErrors('source');
    }

    public function test_admin_filters_by_source_and_exports(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $product = Product::factory()->create(['name' => 'Outdoor P3.91', 'sku' => 'OD-391']);
        ContactMessage::factory()->create(['name' => 'Contact Person']);
        ContactMessage::factory()->create(['name' => 'Product Person', 'source' => 'product', 'product_id' => $product->id, 'company' => 'Stage Pro']);
        ContactMessage::factory()->create(['name' => '@Widget Person', 'source' => 'widget']);

        $this->get('/admin/contact-messages?source=product')
            ->assertOk()
            ->assertSee('Product Person')
            ->assertDontSee('Contact Person')
            ->assertSee('Outdoor P3.91');

        $message = ContactMessage::query()->where('source', 'product')->sole();
        $this->get("/admin/contact-messages/{$message->id}")->assertSee('商品询盘')->assertSee('Stage Pro')->assertSee('Outdoor P3.91');

        $csv = $this->get('/admin/contact-messages/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Outdoor P3.91 (OD-391)', $csv);
        $this->assertStringContainsString("'@Widget Person", $csv);
        $this->assertStringContainsString('在线客服邮件', $csv);

        $csv = $this->get('/admin/contact-messages/export?source=widget')->streamedContent();
        $this->assertStringNotContainsString('Product Person', $csv);

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ContactMessagesView])->create(), 'admin');
        $this->get('/admin/contact-messages/export')->assertForbidden();
        $this->get('/admin/contact-messages')->assertDontSee('导出 CSV');
    }
}
