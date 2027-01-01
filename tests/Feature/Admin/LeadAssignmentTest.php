<?php

namespace Tests\Feature\Admin;

use App\Enums\InquiryStatus;
use App\Enums\RolePreset;
use App\Mail\InquiryAssigned;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\InquiryNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * 新询盘在打开了「接收新线索」的员工之间轮流分配；员工账号页和个人资料页的开关；
 * 询盘列表的「我的 / 全部 / 未分配」和批量指派。
 */
class LeadAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function salesperson(string $name, array $attributes = []): Admin
    {
        return Admin::factory()->role(RolePreset::Manager)->create(['name' => $name, 'receives_leads' => true, ...$attributes]);
    }

    /**
     * 前台提交一条询盘，返回新保存的询盘（机器人提交不保存，返回 null）。
     *
     * @param  array<string, mixed>  $overrides
     */
    private function submit(array $overrides = []): ?ContactMessage
    {
        // 联系表单每个 IP 10 分钟只能提交 5 次
        Cache::flush();
        $lastId = (int) ContactMessage::query()->max('id');

        $this->post(route('contact.store'), [
            'name' => 'Jane Buyer',
            'email' => 'jane@example.com',
            'message' => 'Please quote 40 cabinets.',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
            'website' => '',
            ...$overrides,
        ])->assertRedirect();

        return ContactMessage::query()->where('id', '>', $lastId)->first();
    }

    public function test_new_inquiries_take_turns_between_salespeople(): void
    {
        $this->salesperson('Amy');
        $this->salesperson('Ben');
        $this->salesperson('Cleo');

        $names = collect(range(1, 6))->map(fn () => $this->submit()?->assignee?->name)->all();

        $this->assertSame(['Amy', 'Ben', 'Cleo', 'Amy', 'Ben', 'Cleo'], $names);
    }

    public function test_paused_inactive_and_unqualified_staff_are_skipped(): void
    {
        $paused = $this->salesperson('Paused Pat', ['leads_paused' => true]);
        $this->salesperson('Inactive Ian', ['is_active' => false]);
        Admin::factory()->withPermissions(['contact_messages.view'])->create(['name' => 'Viewer Vic', 'receives_leads' => true]);
        Admin::factory()->withPermissions(['quotes.update'])->create(['name' => 'Quote Quinn', 'receives_leads' => true]);
        Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Office Olga']);
        $amy = $this->salesperson('Amy');

        $this->assertSame('Amy', $this->submit()?->assignee?->name);
        $this->assertSame('Amy', $this->submit()?->assignee?->name);

        $this->assertNull($paused->fresh()->last_lead_assigned_at);
        $this->assertNotNull($amy->fresh()->last_lead_assigned_at);
    }

    public function test_without_candidates_the_inquiry_stays_unassigned(): void
    {
        $this->salesperson('Paused Pat', ['leads_paused' => true]);

        $message = $this->submit();

        $this->assertNotNull($message);
        $this->assertNull($message->assigned_admin_id);
        $this->assertSame(0, $message->notes()->count());
        Mail::assertNotQueued(InquiryAssigned::class);
    }

    public function test_bots_are_not_assigned_and_do_not_use_up_a_turn(): void
    {
        $this->salesperson('Amy');
        $ben = $this->salesperson('Ben');

        $this->assertSame('Amy', $this->submit()?->assignee?->name);
        $this->assertNull($this->submit(['website' => 'https://spam.example']));
        $this->assertNull($ben->fresh()->last_lead_assigned_at);
        $this->assertSame('Ben', $this->submit()?->assignee?->name);

        $this->assertSame(2, ContactMessage::query()->count());
        Mail::assertQueued(InquiryAssigned::class, 2);
    }

    public function test_the_automatic_assignment_is_on_the_timeline_and_emailed(): void
    {
        $amy = $this->salesperson('Amy', ['email' => 'amy@example.com']);

        $message = $this->submit(['name' => 'Jane Buyer']);

        $note = $message->notes()->sole();
        $this->assertSame(InquiryNote::TYPE_AUTO_ASSIGN, $note->type);
        $this->assertNull($note->admin_id);
        $this->assertSame($amy->id, $message->assigned_admin_id);
        // 系统分配不算跟进
        $this->assertNull($message->last_activity_at);

        Mail::assertQueued(InquiryAssigned::class, fn (InquiryAssigned $mail) => $mail->hasTo('amy@example.com')
            && $mail->assignedBy === null
            && $mail->hasReplyTo('jane@example.com'));
        $mail = new InquiryAssigned($message);
        $this->assertSame('新询盘自动分配给你：Jane Buyer', $mail->envelope()->subject);
        $this->assertMatchesRegularExpression('/系统把 <strong[^>]*>Jane Buyer<\/strong>（jane@example\.com）的联系页留言自动分配给了你/u', $mail->render());

        $this->actingAs($amy, 'admin')->get("/admin/contact-messages/{$message->id}")->assertOk()
            ->assertSee('系统自动分配给 Amy')
            ->assertDontSee('已删除的管理员');
    }

    public function test_salespeople_open_the_list_on_their_own_inquiries(): void
    {
        $amy = $this->salesperson('Amy');
        $ben = $this->salesperson('Ben');
        ContactMessage::factory()->create(['name' => 'Mine Mary', 'assigned_admin_id' => $amy->id]);
        ContactMessage::factory()->status(InquiryStatus::Following)->create(['name' => 'Other Otto', 'assigned_admin_id' => $ben->id]);
        ContactMessage::factory()->create(['name' => 'Nobody Nick']);

        $this->actingAs($amy, 'admin');
        $this->get('/admin/contact-messages')->assertOk()
            ->assertSee('Mine Mary')->assertDontSee('Other Otto')->assertDontSee('Nobody Nick')
            ->assertSee('?assignee=all', false)
            // 负责人的「全部」和状态的「全部状态」并排时分得清
            ->assertSeeInOrder(['aria-label="负责人"', '我的', '全部', '未分配', 'aria-label="状态"', '全部状态', '新询盘'], false)
            ->assertViewHas('scopeCounts', ['mine' => 1, 'all' => 3, 'none' => 1])
            ->assertViewHas('counts', fn (array $c) => $c['all'] === 1 && $c['new'] === 1 && $c['following'] === 0);

        $this->get('/admin/contact-messages?assignee=all')->assertSee('Mine Mary')->assertSee('Other Otto')->assertSee('Nobody Nick');
        $this->get('/admin/contact-messages?assignee=none')->assertSee('Nobody Nick')->assertDontSee('Mine Mary')->assertDontSee('Other Otto');

        // 状态标签保留「全部 / 未分配」，标签上的数量只算当前范围
        $this->get('/admin/contact-messages?assignee=all&status=following')
            ->assertSee('Other Otto')->assertDontSee('Mine Mary')
            ->assertSee('assignee=all&amp;status=new', false)
            ->assertViewHas('scopeCounts', ['mine' => 0, 'all' => 1, 'none' => 0])
            ->assertViewHas('counts', fn (array $c) => $c['all'] === 3 && $c['following'] === 1);

        // 搜索后「重置」留在当前负责人标签；在「全部」里可以按某个负责人筛选
        $this->get('/admin/contact-messages?assignee=all&q=Mary')->assertSee('Mine Mary')->assertDontSee('Other Otto')
            ->assertSee('href="'.route('admin.contact-messages.index', ['assignee' => 'all']).'"', false);
        $this->get("/admin/contact-messages?assignee={$ben->id}")->assertSee('Other Otto')->assertDontSee('Mine Mary')
            ->assertSee('<option value="'.$ben->id.'" selected>', false);

        // 导出跟着当前范围
        $this->get('/admin/contact-messages')->assertSee(route('admin.contact-messages.export', ['assignee' => 'mine']), false);

        // 没有分给自己的询盘时说明去哪里看
        $this->actingAs($this->salesperson('Cleo'), 'admin')->get('/admin/contact-messages')->assertSee('还没有分配给你的询盘');

        // 不接线索的人默认看全部
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get('/admin/contact-messages')->assertSee('Mine Mary')->assertSee('Other Otto')->assertSee('Nobody Nick')
            ->assertSee('?assignee=mine', false);
    }

    public function test_bulk_assign(): void
    {
        $manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia']);
        $carl = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Carl', 'email' => 'carl@example.com']);
        $catalog = Admin::factory()->role(RolePreset::Catalog)->create();
        $messages = ContactMessage::factory()->count(2)->create();
        $already = ContactMessage::factory()->create(['assigned_admin_id' => $carl->id]);
        $this->actingAs($manager, 'admin');

        $this->get('/admin/contact-messages')->assertSee('批量指派')->assertSee(route('admin.contact-messages.bulk-assign'), false);

        $this->post('/admin/contact-messages/bulk-assign', ['ids' => [...$messages->modelKeys(), $already->id], 'assignee' => $carl->id])
            ->assertSessionHas('success', '已把 2 条询盘指派给 Carl。');
        $this->assertSame(3, ContactMessage::query()->where('assigned_admin_id', $carl->id)->count());
        $this->assertSame(2, InquiryNote::query()->where('type', InquiryNote::TYPE_ASSIGN)->where('admin_id', $manager->id)->count());
        Mail::assertQueued(InquiryAssigned::class, fn (InquiryAssigned $mail) => $mail->hasTo('carl@example.com') && $mail->assignedBy?->is($manager));
        Mail::assertQueued(InquiryAssigned::class, 2);

        $this->post('/admin/contact-messages/bulk-assign', ['ids' => [$already->id], 'assignee' => 'none'])
            ->assertSessionHas('success', '已取消 1 条询盘的负责人。');
        $this->assertNull($already->fresh()->assigned_admin_id);

        // 只能指派给能查看询盘的启用管理员
        $this->post('/admin/contact-messages/bulk-assign', ['ids' => $messages->modelKeys(), 'assignee' => $catalog->id])
            ->assertSessionHas('error', '只能指派给能查看询盘的启用管理员。');
        $this->post('/admin/contact-messages/bulk-assign', ['ids' => $messages->modelKeys(), 'assignee' => ''])
            ->assertSessionHas('error', '请选择负责人。');
        $this->assertSame(2, ContactMessage::query()->where('assigned_admin_id', $carl->id)->count());

        $this->actingAs(Admin::factory()->withPermissions(['contact_messages.view'])->create(), 'admin');
        $this->get('/admin/contact-messages')->assertDontSee('批量指派');
        $this->post('/admin/contact-messages/bulk-assign', ['ids' => $messages->modelKeys(), 'assignee' => $carl->id])->assertForbidden();
    }

    public function test_account_managers_set_who_receives_leads(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $staff = Admin::factory()->role(RolePreset::Manager)->create();
        $fields = ['name' => $staff->name, 'email' => $staff->email, 'role_id' => $staff->role_id, 'is_active' => '1'];

        $this->get("/admin/admin-accounts/{$staff->id}/edit")->assertOk()
            ->assertSee('接收新线索')->assertSee('Receive leads')
            ->assertSee('暂停接单（请假）')->assertSee('Pause leads');

        $this->put("/admin/admin-accounts/{$staff->id}", [...$fields, 'receives_leads' => '1', 'leads_paused' => '1'])->assertSessionHasNoErrors();
        $staff->refresh();
        $this->assertTrue($staff->receives_leads);
        $this->assertTrue($staff->leads_paused);

        $this->put("/admin/admin-accounts/{$staff->id}", [...$fields, 'receives_leads' => 'maybe'])
            ->assertSessionHasErrors(['receives_leads' => '接收新线索只能选择是或否。']);

        $this->post('/admin/admin-accounts', [
            'name' => 'Sally Sales', 'email' => 'sally@example.com', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'role_id' => RolePreset::Manager->role()->id, 'is_active' => '1', 'receives_leads' => '1', 'leads_paused' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Admin::query()->where('email', 'sally@example.com')->sole()->receives_leads);

        // 只能查看账号的人改不了
        $this->actingAs(Admin::factory()->withPermissions(['admins.view'])->create(), 'admin');
        $this->put("/admin/admin-accounts/{$staff->id}", [...$fields, 'receives_leads' => '0'])->assertForbidden();
        $this->assertTrue($staff->fresh()->receives_leads);
    }

    public function test_salespeople_pause_themselves_on_the_profile_page(): void
    {
        $amy = $this->salesperson('Amy');
        $this->actingAs($amy, 'admin');

        $this->get('/admin/profile')->assertOk()->assertSee('暂停接单（请假）')->assertSee('name="leads_paused"', false);

        $this->put('/admin/profile/leads', ['leads_paused' => '1', 'receives_leads' => '0'])
            ->assertSessionHas('success', '已暂停接单，新线索不会再分给你。');
        $amy->refresh();
        $this->assertTrue($amy->leads_paused);
        $this->assertTrue($amy->receives_leads);

        $this->put('/admin/profile/leads', ['leads_paused' => '0'])->assertSessionHas('success', '已恢复接单。');
        $this->assertFalse($amy->fresh()->leads_paused);

        // 不接线索的人看到说明，没有开关；自己不能改账号的人去找同事
        $manager = Admin::factory()->role(RolePreset::Manager)->create();
        $this->actingAs($manager, 'admin');
        $this->get('/admin/profile')->assertOk()->assertSee('没有打开「接收新线索」')->assertDontSee('name="leads_paused"', false)
            ->assertSee('不会自动分到新询盘和报价单。需要接单时，请能管理员工账号的同事在「管理员账号」里为你打开。')->assertDontSee(route('admin.admins.edit', $manager), false);
        // 能管理账号的人（例如店主）直接去改自己的账号
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin');
        $this->get('/admin/profile')->assertOk()->assertSee('没有打开「接收新线索」')
            ->assertSee('不会自动分到新询盘和报价单。需要接单时，到 <a href="'.route('admin.admins.edit', $owner).'"', false)->assertDontSee('请能管理员工账号的同事');
    }
}
