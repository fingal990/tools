<?php

namespace Tests\Feature\Pages;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Support\Admin\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class AdminContactMessagesTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
    }

    public function test_the_list_with_tabs_and_search(): void
    {
        ContactMessage::factory()->create(['name' => 'Unread Ursula', 'message' => 'Do you ship to Norway please?']);
        ContactMessage::factory()->handled()->create(['name' => 'Done Dan', 'order_number' => '100777']);

        $this->get('/admin/contact-messages')->assertOk()->assertSee('Unread Ursula')->assertSee('Done Dan')->assertSee('未处理');
        $this->get('/admin/contact-messages?status=unhandled')->assertSee('Unread Ursula')->assertDontSee('Done Dan');
        $this->get('/admin/contact-messages?status=handled')->assertSee('Done Dan')->assertDontSee('Unread Ursula');
        $this->get('/admin/contact-messages?q=Norway')->assertSee('Unread Ursula')->assertDontSee('Done Dan');
        $this->get('/admin/contact-messages?q=100777')->assertSee('Done Dan')->assertDontSee('Unread Ursula');
        // 没有联系页时提示
        $this->get('/admin/contact-messages')->assertSee('还没有使用「联系我们」模板的页面');
    }

    public function test_the_menu_badge_counts_unhandled_messages(): void
    {
        ContactMessage::factory()->count(2)->create();
        ContactMessage::factory()->handled()->create();

        $this->get('/admin')->assertSee(route('admin.contact-messages.index'));
        $groups = app(Navigation::class)->groups(auth('admin')->user());
        $item = collect($groups)->flatMap(fn ($g) => $g['items'])->firstWhere('label', '客户留言与询盘');
        $this->assertSame(2, $item['badge']);
    }

    public function test_the_detail_page_and_handling(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Jane', 'email' => 'jane@example.com', 'message' => "Hello\nSecond line"]);

        $this->get("/admin/contact-messages/{$message->id}")
            ->assertOk()
            ->assertSee('Second line')
            ->assertSee('mailto:jane@example.com', false)
            ->assertSee('标记为已处理');

        $this->patch("/admin/contact-messages/{$message->id}", ['handled' => '1'])->assertSessionHas('success', '已标记为已处理。');
        $this->assertTrue($message->fresh()->isHandled());
        $this->get("/admin/contact-messages/{$message->id}")->assertSee('改回未处理');

        $this->patch("/admin/contact-messages/{$message->id}", ['handled' => '0'])->assertSessionHas('success', '已改回未处理。');
        $this->assertFalse($message->fresh()->isHandled());
    }

    public function test_a_matching_order_is_linked(): void
    {
        $order = $this->placeTestOrder();
        $message = ContactMessage::factory()->create(['email' => strtoupper($order->email), 'order_number' => '#'.$order->number]);
        $stranger = ContactMessage::factory()->create(['email' => 'someone-else@example.com', 'order_number' => (string) $order->number]);

        $this->get("/admin/contact-messages/{$message->id}")->assertSee(route('admin.orders.show', $order), false);
        // 邮箱对不上的订单号不链接，免得泄露别人的订单
        $this->get("/admin/contact-messages/{$stranger->id}")->assertDontSee(route('admin.orders.show', $order), false);

        $this->actingAs(Admin::factory()->withPermissions(['contact_messages.view'])->create(), 'admin');
        $this->get("/admin/contact-messages/{$message->id}")->assertOk()->assertDontSee(route('admin.orders.show', $order), false);
    }

    public function test_messages_can_be_deleted(): void
    {
        $messages = ContactMessage::factory()->count(3)->create();

        $this->delete("/admin/contact-messages/{$messages[0]->id}")->assertRedirect('/admin/contact-messages');
        $this->post('/admin/contact-messages/bulk-destroy', ['ids' => [$messages[1]->id, $messages[2]->id]])
            ->assertSessionHas('success', '已删除 2 条留言。');

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_view_only_access(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['contact_messages.view'])->create(), 'admin');
        $message = ContactMessage::factory()->create();

        $this->get('/admin/contact-messages')->assertOk()->assertDontSee('action="'.route('admin.contact-messages.destroy', $message).'"', false);
        $this->get("/admin/contact-messages/{$message->id}")->assertOk()->assertDontSee('标记为已处理');
        $this->patch("/admin/contact-messages/{$message->id}", ['handled' => '1'])->assertForbidden();
        $this->delete("/admin/contact-messages/{$message->id}")->assertForbidden();
        $this->post('/admin/contact-messages/bulk-destroy', ['ids' => [$message->id]])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/contact-messages')->assertForbidden();
    }

    public function test_the_permission_catalogue(): void
    {
        $sales = collect(AdminPermission::groups())->firstWhere('title', '销售管理');
        $this->assertSame('客户留言与询盘', collect($sales['modules'])->firstWhere('key', 'contact_messages')['label']);
        $this->assertSame('编辑（标记已处理）', AdminPermission::ContactMessagesUpdate->label());
        $this->assertTrue(RolePreset::Manager->role()->allows(AdminPermission::ContactMessagesDelete));
        $this->assertFalse(RolePreset::Fulfillment->role()->allows(AdminPermission::ContactMessagesView));
    }
}
