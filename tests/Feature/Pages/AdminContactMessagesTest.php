<?php

namespace Tests\Feature\Pages;

use App\Enums\AdminPermission;
use App\Enums\InquiryStatus;
use App\Enums\RolePreset;
use App\Mail\InquiryAssigned;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\InquiryNote;
use App\Models\Product;
use App\Support\Admin\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class AdminContactMessagesTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private Admin $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia Manager']);
        $this->actingAs($this->manager, 'admin');
    }

    public function test_the_list_with_status_tabs_filters_and_search(): void
    {
        $colleague = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Carl Colleague']);
        $product = Product::factory()->create(['name' => 'P3.91 Rental']);
        ContactMessage::factory()->create(['name' => 'Unread Ursula', 'message' => 'Do you ship to Norway please?']);
        ContactMessage::factory()->status(InquiryStatus::Quoted)->create(['name' => 'Quoted Quinn', 'order_number' => '100777', 'assigned_admin_id' => $this->manager->id]);
        ContactMessage::factory()->product($product)->status(InquiryStatus::Following)->create(['name' => 'Product Paula', 'assigned_admin_id' => $colleague->id, 'quantity' => '24 cabinets']);

        $this->get('/admin/contact-messages')->assertOk()
            ->assertSee('Unread Ursula')->assertSee('Quoted Quinn')->assertSee('Product Paula')
            ->assertSee('新询盘')->assertSee('24 cabinets')
            ->assertViewHas('counts', fn (array $c) => $c['all'] === 3 && $c['new'] === 1 && $c['quoted'] === 1 && $c['following'] === 1 && $c['won'] === 0);

        $this->get('/admin/contact-messages?status=new')->assertSee('Unread Ursula')->assertDontSee('Quoted Quinn');
        $this->get('/admin/contact-messages?status=quoted')->assertSee('Quoted Quinn')->assertDontSee('Unread Ursula');
        $this->get('/admin/contact-messages?assignee=mine')->assertSee('Quoted Quinn')->assertDontSee('Product Paula')->assertDontSee('Unread Ursula');
        $this->get('/admin/contact-messages?assignee=none')->assertSee('Unread Ursula')->assertDontSee('Quoted Quinn');
        $this->get("/admin/contact-messages?assignee={$colleague->id}")->assertSee('Product Paula')->assertDontSee('Quoted Quinn');
        $this->get("/admin/contact-messages?product={$product->id}")->assertSee('Product Paula')->assertSee('商品：P3.91 Rental')->assertDontSee('Unread Ursula');
        $this->get('/admin/contact-messages?q=Norway')->assertSee('Unread Ursula')->assertDontSee('Quoted Quinn');
        $this->get('/admin/contact-messages?q=100777')->assertSee('Quoted Quinn')->assertDontSee('Unread Ursula');

        // 没有联系页时提示
        $this->get('/admin/contact-messages')->assertSee('还没有使用「联系我们」模板的页面');
    }

    public function test_the_menu_badge_counts_new_inquiries(): void
    {
        ContactMessage::factory()->count(2)->create();
        ContactMessage::factory()->status(InquiryStatus::Following)->create();

        $this->get('/admin')->assertSee(route('admin.contact-messages.index'));

        $groups = app(Navigation::class)->groups(auth('admin')->user());
        $item = collect($groups)->flatMap(fn ($g) => $g['items'])->firstWhere('label', '询盘管理');
        $this->assertSame(2, $item['badge']);
    }

    public function test_following_up_records_a_timeline_and_notifies_the_assignee(): void
    {
        Mail::fake();
        $colleague = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Carl Colleague', 'email' => 'carl@example.com']);
        Admin::factory()->role(RolePreset::Catalog)->create(['name' => 'Cathy Catalog']);
        $message = ContactMessage::factory()->create(['name' => 'Jane', 'email' => 'jane@example.com', 'message' => "Hello\nSecond line"]);

        $this->get("/admin/contact-messages/{$message->id}")->assertOk()
            ->assertSee('Second line')
            ->assertSee('mailto:jane@example.com', false)
            ->assertSee('还没有跟进记录')
            ->assertSee('Carl Colleague')
            ->assertDontSee('Cathy Catalog', false);

        $this->patch("/admin/contact-messages/{$message->id}", ['status' => 'following', 'assigned_admin_id' => $colleague->id])
            ->assertSessionHas('success', '已保存：状态改为「跟进中」、指派给 Carl Colleague。');
        Mail::assertQueued(InquiryAssigned::class, fn (InquiryAssigned $mail) => $mail->hasTo('carl@example.com') && $mail->hasReplyTo('jane@example.com'));

        $this->patch("/admin/contact-messages/{$message->id}", ['note' => 'Sent the price list.'])->assertSessionHas('success', '已保存：添加了跟进备注。');
        $this->patch("/admin/contact-messages/{$message->id}", ['status' => 'following', 'assigned_admin_id' => $colleague->id])->assertSessionHas('success', '没有修改。');

        // 指派给自己：不发邮件
        $this->patch("/admin/contact-messages/{$message->id}", ['assigned_admin_id' => $this->manager->id]);
        Mail::assertQueued(InquiryAssigned::class, 1);

        // 不能指派给看不到询盘的管理员
        $catalog = Admin::query()->where('name', 'Cathy Catalog')->sole();
        $this->patch("/admin/contact-messages/{$message->id}", ['assigned_admin_id' => $catalog->id])->assertSessionHasErrors('assigned_admin_id');

        $message->refresh();
        $this->assertSame(InquiryStatus::Following, $message->status);
        $this->assertSame($this->manager->id, $message->assigned_admin_id);
        $this->assertNotNull($message->last_activity_at);
        $this->assertSame([InquiryNote::TYPE_ASSIGN, InquiryNote::TYPE_NOTE, InquiryNote::TYPE_ASSIGN, InquiryNote::TYPE_STATUS], $message->notes()->pluck('type')->all());

        $this->get("/admin/contact-messages/{$message->id}")
            ->assertSeeInOrder(['指派给 Mia Manager', 'Sent the price list.', '指派给 Carl Colleague', '状态：新询盘 → 跟进中']);
    }

    public function test_bulk_status_change(): void
    {
        $messages = ContactMessage::factory()->count(2)->create();
        $done = ContactMessage::factory()->status(InquiryStatus::Won)->create();

        $this->post('/admin/contact-messages/bulk-status', ['ids' => [...$messages->modelKeys(), $done->id], 'status' => 'invalid'])
            ->assertSessionHas('success', '已把 3 条询盘改为「无效」。');
        $this->assertSame(3, ContactMessage::query()->where('status', 'invalid')->count());

        $this->post('/admin/contact-messages/bulk-status', ['ids' => [$done->id], 'status' => 'nope'])->assertSessionHasErrors('status');
    }

    public function test_the_export_has_follow_up_columns(): void
    {
        $message = ContactMessage::factory()->status(InquiryStatus::Quoted)->create(['name' => 'Quinn', 'assigned_admin_id' => $this->manager->id, 'quantity' => '40 cabinets', 'application' => 'Sports']);
        $message->notes()->create(['admin_id' => $this->manager->id, 'type' => InquiryNote::TYPE_NOTE, 'body' => 'Called']);
        $message->notes()->create(['admin_id' => $this->manager->id, 'type' => InquiryNote::TYPE_STATUS, 'meta' => ['from' => 'new', 'to' => 'quoted']]);

        $csv = $this->get('/admin/contact-messages/export?status=quoted')->assertOk()->streamedContent();

        $this->assertStringContainsString('状态,负责人,跟进次数,最后跟进', $csv);
        $this->assertStringContainsString('已报价,"Mia Manager",1,', $csv);
        $this->assertStringContainsString('"40 cabinets"', $csv);
        $this->assertStringContainsString('Sports', $csv);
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

        $this->delete("/admin/contact-messages/{$messages[0]->id}")->assertRedirect('/admin/contact-messages')->assertSessionHas('success', '询盘已删除。');
        $this->post('/admin/contact-messages/bulk-destroy', ['ids' => [$messages[1]->id, $messages[2]->id]])
            ->assertSessionHas('success', '已删除 2 条询盘。');

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_view_only_access(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['contact_messages.view'])->create(), 'admin');
        $message = ContactMessage::factory()->create();

        $this->get('/admin/contact-messages')->assertOk()->assertDontSee('action="'.route('admin.contact-messages.destroy', $message).'"', false);
        $this->get("/admin/contact-messages/{$message->id}")->assertOk()->assertDontSee('添加跟进记录')->assertDontSee('name="status"', false);
        $this->patch("/admin/contact-messages/{$message->id}", ['status' => 'won'])->assertForbidden();
        $this->post('/admin/contact-messages/bulk-status', ['ids' => [$message->id], 'status' => 'won'])->assertForbidden();
        $this->delete("/admin/contact-messages/{$message->id}")->assertForbidden();
        $this->post('/admin/contact-messages/bulk-destroy', ['ids' => [$message->id]])->assertForbidden();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        $this->get('/admin/contact-messages')->assertForbidden();
    }

    public function test_the_permission_catalogue(): void
    {
        $sales = collect(AdminPermission::groups())->firstWhere('title', '待处理');

        $this->assertSame('询盘管理', collect($sales['modules'])->firstWhere('key', 'contact_messages')['label']);
        $this->assertSame('编辑（状态、跟进、指派、回复客户）', AdminPermission::ContactMessagesUpdate->label());
        $this->assertTrue(RolePreset::Manager->role()->allows(AdminPermission::ContactMessagesDelete));
        $this->assertFalse(RolePreset::Fulfillment->role()->allows(AdminPermission::ContactMessagesView));
    }
}
