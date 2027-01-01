<?php

namespace Tests\Feature\Quote;

use App\Enums\QuoteStatus;
use App\Enums\RolePreset;
use App\Mail\QuoteAssigned;
use App\Models\Admin;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Services\Quote\QuoteCalculator;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 报价单的负责人和跟进记录：顾客第一次提交时自动分配，详情页的「状态和负责人」和「跟进记录」，
 * 列表的「我的 / 全部 / 未分配」和批量指派，导出的跟进列。
 */
class QuoteFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
        $this->seed(DemoLedSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function salesperson(string $name, array $attributes = []): Admin
    {
        return Admin::factory()->role(RolePreset::Manager)->create(['name' => $name, 'receives_leads' => true, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function quote(array $attributes = []): Quote
    {
        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $quote = Quote::fromScreenQuote(app(QuoteCalculator::class)->forSize($cabinet, 2, 3), null, '127.0.0.1', 'Test');
        $quote->update($attributes);

        return $quote;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function submittedQuote(array $attributes = []): Quote
    {
        return $this->quote(['status' => QuoteStatus::Submitted, 'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'submitted_at' => now(), ...$attributes]);
    }

    /**
     * 顾客在前台报价单页提交询盘。
     *
     * @param  array<string, mixed>  $overrides
     */
    private function submit(Quote $quote, array $overrides = []): void
    {
        // 报价询盘每个 IP 10 分钟只能提交 5 次，和联系表单共用计数
        Cache::flush();
        $this->post(route('quotes.inquiry', $quote), [
            'name' => 'Ana Lopez',
            'email' => 'ana@example.com',
            'message' => 'Outdoor festival in May.',
            '_t' => Crypt::encryptString((string) now()->subMinute()->timestamp),
            ...$overrides,
        ])->assertRedirect();
    }

    public function test_the_first_submission_assigns_the_quote_and_a_repeat_does_not(): void
    {
        $amy = $this->salesperson('Amy', ['email' => 'amy@example.com']);
        $ben = $this->salesperson('Ben');
        $quote = $this->quote();

        $this->submit($quote);

        $quote->refresh();
        $this->assertSame(QuoteStatus::Submitted, $quote->status);
        $this->assertSame($amy->id, $quote->assigned_admin_id);
        $note = $quote->notes()->sole();
        $this->assertSame(QuoteNote::TYPE_AUTO_ASSIGN, $note->type);
        $this->assertNull($note->admin_id);
        // 系统分配不算跟进
        $this->assertNull($quote->last_activity_at);
        Mail::assertQueued(QuoteAssigned::class, fn (QuoteAssigned $mail) => $mail->hasTo('amy@example.com')
            && $mail->assignedBy === null
            && $mail->hasReplyTo('ana@example.com'));

        // 再次提交：不重新分配，也不占 Ben 的次序
        $this->submit($quote, ['message' => 'Any update?']);
        $quote->refresh();
        $this->assertSame($amy->id, $quote->assigned_admin_id);
        $this->assertSame(1, $quote->notes()->count());
        $this->assertNull($ben->fresh()->last_lead_assigned_at);
        Mail::assertQueued(QuoteAssigned::class, 1);

        $next = $this->quote();
        $this->submit($next);
        $this->assertSame($ben->id, $next->fresh()->assigned_admin_id);

        $this->actingAs($amy, 'admin')->get("/admin/quotes/{$quote->id}")->assertOk()
            ->assertSee('系统自动分配给 Amy')
            ->assertDontSee('已删除的管理员');
    }

    public function test_assigned_quotes_bots_and_quotes_without_candidates_are_left_alone(): void
    {
        // 只能处理询盘的人分不到报价单
        Admin::factory()->withPermissions(['contact_messages.update'])->create(['name' => 'Inquiry Ivy', 'receives_leads' => true]);
        $quote = $this->quote();
        $this->submit($quote);
        $quote->refresh();
        $this->assertSame(QuoteStatus::Submitted, $quote->status);
        $this->assertNull($quote->assigned_admin_id);
        $this->assertSame(0, $quote->notes()->count());

        // 只有第一次提交时分配：之后有了业务员，再提交也留在未分配
        $cleo = $this->salesperson('Cleo');
        $this->submit($quote);
        $this->assertNull($quote->fresh()->assigned_admin_id);
        $this->assertNull($cleo->fresh()->last_lead_assigned_at);

        // 提交前已经有负责人：保持不变
        $dan = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Dan']);
        $owned = $this->quote(['assigned_admin_id' => $dan->id]);
        $this->submit($owned);
        $this->assertSame($dan->id, $owned->fresh()->assigned_admin_id);
        $this->assertNull($cleo->fresh()->last_lead_assigned_at);

        // 机器人提交不分配
        $botQuote = $this->quote();
        $this->submit($botQuote, ['website' => 'https://spam.example']);
        $this->assertSame(QuoteStatus::Generated, $botQuote->fresh()->status);
        $this->assertNull($botQuote->fresh()->assigned_admin_id);
        $this->assertNull($cleo->fresh()->last_lead_assigned_at);

        Mail::assertNotQueued(QuoteAssigned::class);
    }

    public function test_assigning_on_the_detail_page_emails_the_assignee(): void
    {
        $manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia']);
        $carl = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Carl', 'email' => 'carl@example.com']);
        $catalog = Admin::factory()->role(RolePreset::Catalog)->create(['name' => 'Cathy Catalog']);
        $quote = $this->submittedQuote(['company' => 'Stage Pro', 'phone' => '+34 600 000 000', 'message' => 'Festival stage']);
        $this->actingAs($manager, 'admin');

        $this->get("/admin/quotes/{$quote->id}")->assertOk()->assertSee('Carl')->assertDontSee('Cathy Catalog');
        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'contacted', 'assigned_admin_id' => $carl->id])
            ->assertSessionHas('success', '已保存：状态改为「已联系」、指派给 Carl。');
        Mail::assertQueued(QuoteAssigned::class, fn (QuoteAssigned $mail) => $mail->hasTo('carl@example.com')
            && $mail->assignedBy?->is($manager)
            && $mail->hasReplyTo('ana@example.com'));

        $mail = new QuoteAssigned($quote->fresh(), $manager);
        $this->assertSame("报价单已指派给你：{$quote->number}（Ana Lopez）", $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertMatchesRegularExpression('/Mia 把 <strong[^>]*>Ana Lopez<\/strong>（ana@example\.com）的报价单 '.preg_quote($quote->number, '/').' 指派给了你/u', $html);
        $this->assertStringContainsString('Stage Pro', $html);
        $this->assertStringContainsString('$3,720.00', $html);
        $this->assertStringContainsString('P4.81', $html);
        $this->assertStringContainsString('Festival stage', $html);
        $this->assertStringContainsString(route('admin.quotes.show', $quote), $html);

        $auto = new QuoteAssigned($quote->fresh());
        $this->assertSame("新报价单自动分配给你：{$quote->number}（Ana Lopez）", $auto->envelope()->subject);
        $this->assertMatchesRegularExpression('/系统把 <strong[^>]*>Ana Lopez<\/strong>（ana@example\.com）的报价单 '.preg_quote($quote->number, '/').' 自动分配给了你/u', $auto->render());

        // 还没提交询盘的报价单也能指派，邮件里没有顾客邮箱可回复
        $generated = $this->quote();
        $this->assertSame("报价单已指派给你：{$generated->number}", (new QuoteAssigned($generated, $manager))->envelope()->subject);
        $this->assertSame([], (new QuoteAssigned($generated, $manager))->envelope()->replyTo);

        // 指派给自己：不发邮件
        $this->patch("/admin/quotes/{$quote->id}", ['assigned_admin_id' => $manager->id])->assertSessionHas('success', '已保存：指派给 Mia。');
        Mail::assertQueued(QuoteAssigned::class, 1);

        // 只能指派给能查看报价单的启用管理员
        $this->patch("/admin/quotes/{$quote->id}", ['assigned_admin_id' => $catalog->id])->assertSessionHasErrors('assigned_admin_id');
        $this->assertSame($manager->id, $quote->fresh()->assigned_admin_id);
    }

    public function test_the_timeline_records_status_assignment_and_notes(): void
    {
        $manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia']);
        $carl = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Carl']);
        $quote = $this->submittedQuote();
        $this->actingAs($manager, 'admin');

        $this->get("/admin/quotes/{$quote->id}")->assertOk()
            ->assertSee('状态和负责人')
            ->assertSee('跟进记录')
            ->assertSee('添加备注')
            ->assertSee('还没有跟进记录')
            ->assertDontSee('name="admin_note"', false)
            // 状态下拉框里没有「已生成」
            ->assertSee('<option value="contacted"', false)
            ->assertDontSee('<option value="generated"', false);

        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'contacted'])->assertSessionHas('success', '已保存：状态改为「已联系」。');
        $this->patch("/admin/quotes/{$quote->id}", ['note' => 'Sent the drawings.'])->assertSessionHas('success', '已保存：添加了跟进备注。');
        $this->patch("/admin/quotes/{$quote->id}", ['assigned_admin_id' => $carl->id])->assertSessionHas('success', '已保存：指派给 Carl。');
        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'contacted', 'assigned_admin_id' => $carl->id])->assertSessionHas('success', '没有修改。');
        // 旧的内部备注字段不再保存
        $this->patch("/admin/quotes/{$quote->id}", ['admin_note' => 'Overwrite'])->assertSessionHas('success', '没有修改。');

        $quote->refresh();
        $this->assertSame(QuoteStatus::Contacted, $quote->status);
        $this->assertSame($carl->id, $quote->assigned_admin_id);
        $this->assertNotNull($quote->last_activity_at);
        $this->assertNull($quote->admin_note);
        $this->assertSame([QuoteNote::TYPE_ASSIGN, QuoteNote::TYPE_NOTE, QuoteNote::TYPE_STATUS], $quote->notes()->pluck('type')->all());
        $this->assertSame($manager->id, $quote->notes()->where('type', QuoteNote::TYPE_NOTE)->value('admin_id'));

        // 迁移过来的旧备注显示成「旧内部备注」
        $quote->notes()->forceCreate(['type' => QuoteNote::TYPE_NOTE, 'body' => 'Wants a rental case.', 'meta' => ['legacy' => true], 'created_at' => now()->subYear()]);
        $this->get("/admin/quotes/{$quote->id}")->assertOk()
            ->assertSeeInOrder(['指派给 Carl', 'Sent the drawings.', '状态：新询盘 → 已联系', '旧内部备注', 'Wants a rental case.'])
            ->assertDontSee('已删除的管理员');

        // 不能改回「已生成」
        $this->patch("/admin/quotes/{$quote->id}", ['status' => 'generated'])->assertSessionHasErrors('status');
        $this->assertSame(QuoteStatus::Contacted, $quote->fresh()->status);
    }

    public function test_long_notes_and_numbers_stay_inside_their_columns(): void
    {
        $quote = $this->submittedQuote();
        $quote->notes()->create(['type' => QuoteNote::TYPE_NOTE, 'body' => 'See https://example.com/'.str_repeat('a', 120)]);
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        // 长网址在时间线里换行，右栏不会被撑宽（手机上整页横向滚动）
        $html = $this->get("/admin/quotes/{$quote->id}")->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, '<div class="min-w-0 space-y-6">'));
        $this->assertMatchesRegularExpression('/<p class="[^"]*break-words[^"]*">See https:/', $html);
        // 列表里报价单号不在连字符处折行
        $this->get('/admin/quotes?assignee=all')->assertSee('<td class="whitespace-nowrap"><a href="'.route('admin.quotes.show', $quote).'"', false);
    }

    public function test_a_quote_not_yet_sent_keeps_its_status_when_it_is_assigned(): void
    {
        $manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia']);
        $quote = $this->quote();
        $this->actingAs($manager, 'admin');

        $this->get("/admin/quotes/{$quote->id}")->assertOk()
            ->assertSee('<option value="">顾客还没提交询盘</option>', false)
            ->assertDontSee('<option value="generated"', false);
        $this->patch("/admin/quotes/{$quote->id}", ['status' => '', 'assigned_admin_id' => $manager->id])->assertSessionHas('success', '已保存：指派给 Mia。');
        $this->assertSame(QuoteStatus::Generated, $quote->fresh()->status);
    }

    public function test_view_only_staff_see_the_timeline_without_forms(): void
    {
        $quote = $this->submittedQuote();
        $quote->notes()->create(['type' => QuoteNote::TYPE_NOTE, 'body' => 'Called back.']);
        $this->actingAs(Admin::factory()->withPermissions(['quotes.view'])->create(), 'admin');

        $this->get("/admin/quotes/{$quote->id}")->assertOk()
            ->assertSee('Called back.')
            ->assertSee('未分配')
            ->assertDontSee('添加备注')
            ->assertDontSee('name="status"', false);
        $this->patch("/admin/quotes/{$quote->id}", ['note' => 'Hi'])->assertForbidden();
    }

    public function test_the_list_shows_mine_all_and_unassigned(): void
    {
        $amy = $this->salesperson('Amy');
        $ben = $this->salesperson('Ben');
        $this->submittedQuote(['name' => 'Mine Mary', 'assigned_admin_id' => $amy->id]);
        $this->submittedQuote(['name' => 'Other Otto', 'status' => QuoteStatus::Contacted, 'assigned_admin_id' => $ben->id]);
        $this->submittedQuote(['name' => 'Nobody Nick']);
        $this->actingAs($amy, 'admin');

        $this->get('/admin/quotes')->assertOk()
            ->assertSee('Mine Mary')->assertDontSee('Other Otto')->assertDontSee('Nobody Nick')
            ->assertSeeInOrder(['aria-label="负责人"', '我的', '全部', '未分配', 'aria-label="状态"', '全部状态', '新询盘'], false)
            ->assertSee('>负责人</th>', false)
            ->assertViewHas('scopeCounts', ['mine' => 1, 'all' => 3, 'none' => 1])
            ->assertViewHas('counts', fn (array $c) => $c['all'] === 1 && $c['submitted'] === 1 && $c['contacted'] === 0)
            ->assertSee(route('admin.quotes.export', ['assignee' => 'mine']), false);
        $this->get('/admin/quotes?assignee=all')->assertSee('Mine Mary')->assertSee('Other Otto')->assertSee('Nobody Nick');
        $this->get('/admin/quotes?assignee=none')->assertSee('Nobody Nick')->assertDontSee('Mine Mary')->assertDontSee('Other Otto');
        $this->get("/admin/quotes?assignee={$ben->id}")->assertSee('Other Otto')->assertDontSee('Mine Mary')
            ->assertSee('<option value="'.$ben->id.'" selected>', false);
        $this->get('/admin/quotes?assignee=all&status=contacted')->assertSee('Other Otto')->assertDontSee('Mine Mary')
            ->assertViewHas('scopeCounts', ['mine' => 0, 'all' => 1, 'none' => 0]);

        $this->actingAs($this->salesperson('Cleo'), 'admin')->get('/admin/quotes')->assertSee('还没有分配给你的报价单');
        // 不接线索的人默认看全部
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get('/admin/quotes')->assertSee('Mine Mary')->assertSee('Other Otto')->assertSee('Nobody Nick')->assertSee('?assignee=mine', false);
    }

    public function test_unassigned_only_counts_quotes_the_customer_has_submitted(): void
    {
        $this->submittedQuote(['name' => 'Nobody Nick']);
        $draft = $this->quote();
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');

        // 只生成、没提交询盘的报价单还不是线索，不进「未分配」
        $this->get('/admin/quotes?assignee=none')->assertOk()
            ->assertSee('Nobody Nick')->assertDontSee($draft->number)
            ->assertViewHas('scopeCounts', ['mine' => 0, 'all' => 2, 'none' => 1])
            ->assertViewHas('counts', fn (array $c) => $c['all'] === 1 && $c['submitted'] === 1 && $c['generated'] === 0);
        $this->get('/admin/quotes?assignee=all')->assertSee('Nobody Nick')->assertSee($draft->number);
        $this->get('/admin/quotes?assignee=none&status=generated')->assertDontSee($draft->number)
            ->assertViewHas('scopeCounts', ['mine' => 0, 'all' => 1, 'none' => 0]);
        $csv = $this->get('/admin/quotes/export?assignee=none')->assertOk()->streamedContent();
        $this->assertStringNotContainsString($draft->number, $csv);
    }

    public function test_bulk_assign(): void
    {
        $manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia']);
        $ben = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Ben', 'email' => 'ben@example.com']);
        $catalog = Admin::factory()->role(RolePreset::Catalog)->create();
        $first = $this->submittedQuote();
        $second = $this->submittedQuote();
        $already = $this->submittedQuote(['assigned_admin_id' => $ben->id]);
        $this->actingAs($manager, 'admin');

        $this->get('/admin/quotes')->assertSee('批量指派')->assertSee(route('admin.quotes.bulk-assign'), false);
        $this->post('/admin/quotes/bulk-assign', ['ids' => [$first->id, $second->id, $already->id], 'assignee' => $ben->id])
            ->assertSessionHas('success', '已把 2 张报价单指派给 Ben。');
        $this->assertSame(3, Quote::query()->where('assigned_admin_id', $ben->id)->count());
        $this->assertSame(2, QuoteNote::query()->where('type', QuoteNote::TYPE_ASSIGN)->where('admin_id', $manager->id)->count());
        Mail::assertQueued(QuoteAssigned::class, 2);

        $this->post('/admin/quotes/bulk-assign', ['ids' => [$already->id], 'assignee' => 'none'])->assertSessionHas('success', '已取消 1 张报价单的负责人。');
        $this->assertNull($already->fresh()->assigned_admin_id);
        $this->post('/admin/quotes/bulk-assign', ['ids' => [$first->id], 'assignee' => $catalog->id])
            ->assertSessionHas('error', '只能指派给能查看报价单的启用管理员。');
        $this->post('/admin/quotes/bulk-assign', ['ids' => [$first->id], 'assignee' => ''])->assertSessionHas('error', '请选择负责人。');
        $this->post('/admin/quotes/bulk-assign', ['assignee' => $ben->id])->assertSessionHas('error', '请先勾选报价单。');

        $this->actingAs(Admin::factory()->withPermissions(['quotes.view'])->create(), 'admin');
        $this->get('/admin/quotes')->assertDontSee('批量指派');
        $this->post('/admin/quotes/bulk-assign', ['ids' => [$first->id], 'assignee' => $ben->id])->assertForbidden();
    }

    public function test_the_export_has_follow_up_columns(): void
    {
        $manager = Admin::factory()->role(RolePreset::Manager)->create(['name' => 'Mia Manager']);
        $quote = $this->submittedQuote(['status' => QuoteStatus::Contacted, 'name' => 'Quinn', 'assigned_admin_id' => $manager->id, 'last_activity_at' => '2027-01-05 14:30:00']);
        $quote->notes()->forceCreate(['admin_id' => $manager->id, 'type' => QuoteNote::TYPE_NOTE, 'body' => 'Called', 'created_at' => now()->subDay()]);
        $quote->notes()->create(['admin_id' => $manager->id, 'type' => QuoteNote::TYPE_NOTE, 'body' => 'Sent the PDF']);
        $quote->notes()->create(['admin_id' => $manager->id, 'type' => QuoteNote::TYPE_STATUS, 'meta' => ['from' => 'submitted', 'to' => 'contacted']]);
        $this->actingAs($manager, 'admin');

        $csv = $this->get('/admin/quotes/export?assignee=all')->assertOk()->streamedContent();

        $this->assertStringContainsString('提交时间,状态,负责人,跟进次数,最后跟进时间,箱体', $csv);
        $this->assertStringContainsString(',已联系,"Mia Manager",2,"2027-01-05 14:30",', $csv);
        $this->assertStringContainsString(',最新备注,报价链接', $csv);
        $this->assertStringContainsString('"Sent the PDF"', $csv);
        $this->assertStringNotContainsString('内部备注', $csv);
    }

    public function test_deleting_quotes_deletes_their_timeline(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $quotes = [$this->submittedQuote(), $this->submittedQuote()];
        foreach ($quotes as $quote) {
            $quote->notes()->create(['type' => QuoteNote::TYPE_NOTE, 'body' => 'Note']);
        }

        $this->delete("/admin/quotes/{$quotes[0]->id}")->assertRedirect('/admin/quotes');
        $this->post('/admin/quotes/bulk-destroy', ['ids' => [$quotes[1]->id]])->assertRedirect('/admin/quotes');

        $this->assertSame(0, QuoteNote::query()->count());
    }
}
