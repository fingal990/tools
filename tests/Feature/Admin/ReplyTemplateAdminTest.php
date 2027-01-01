<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\ReplyTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 设置 → 回复模板：列表、新增、编辑、删除（要设置的编辑权限），编辑页列出占位符；内置 3 条英文模板。
 */
class ReplyTemplateAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_built_in_templates_are_listed_in_the_settings_menu(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->assertSame(['感谢询盘', '发送报价', '跟进催问'], ReplyTemplate::query()->ordered()->pluck('name')->all());
        foreach (ReplyTemplate::query()->get() as $template) {
            $this->assertTrue($template->is_active);
            $this->assertStringContainsString('{customer_name}', $template->body, $template->name);
        }

        $this->get('/admin/reply-templates')->assertOk()
            ->assertSeeInOrder(['设置', '回复模板'])
            ->assertSeeInOrder(['感谢询盘', '发送报价', '跟进催问'])
            ->assertSee(route('admin.reply-templates.create'), false);
    }

    public function test_templates_can_be_created_edited_and_deleted(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin/reply-templates/create')->assertOk()
            ->assertSee('新增回复模板')
            ->assertSee('{customer_name}')
            ->assertSee('{quote_number}')
            ->assertSee('{salesperson}')
            ->assertSee('{store_name}');

        $this->post('/admin/reply-templates', ['name' => '', 'subject' => '', 'body' => ''])
            ->assertSessionHasErrors(['name' => '模板名称不能为空。', 'subject' => '邮件主题不能为空。', 'body' => '正文不能为空。']);

        $this->post('/admin/reply-templates', [
            'name' => '样品报价',
            'subject' => 'Sample price for {customer_name}',
            'body' => "Dear {customer_name},\n\nHere is the sample price.",
            'is_active' => '1',
            'sort' => '5',
        ])->assertRedirect(route('admin.reply-templates.index'))->assertSessionHas('success', '回复模板已添加。');
        $template = ReplyTemplate::query()->where('name', '样品报价')->sole();
        $this->assertTrue($template->is_active);
        $this->assertSame(5, $template->sort);
        $this->assertSame('样品报价', ReplyTemplate::query()->ordered()->value('name'));

        $this->get("/admin/reply-templates/{$template->id}/edit")->assertOk()->assertSee('编辑回复模板：样品报价')->assertSee('删除模板');
        $this->put("/admin/reply-templates/{$template->id}", ['name' => '样品报价（旧）', 'subject' => 'Old', 'body' => 'Old body', 'sort' => '50'])
            ->assertRedirect(route('admin.reply-templates.index'));
        $template->refresh();
        $this->assertSame('样品报价（旧）', $template->name);
        // 没勾选「启用」：停用
        $this->assertFalse($template->is_active);
        $this->get('/admin/reply-templates')->assertSee('停用');

        $this->delete("/admin/reply-templates/{$template->id}")->assertRedirect(route('admin.reply-templates.index'))->assertSessionHas('success', '回复模板已删除。');
        $this->assertModelMissing($template);
    }

    public function test_an_empty_list_offers_the_first_template(): void
    {
        ReplyTemplate::query()->delete();
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get('/admin/reply-templates')->assertOk()
            ->assertSee('还没有回复模板')
            ->assertSee('添加第一个模板');
    }

    public function test_managing_templates_needs_the_settings_permissions(): void
    {
        $template = ReplyTemplate::query()->firstOrFail();

        // 运营经理没有设置权限：能用模板回复客户，但不能管理模板
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $this->get('/admin/reply-templates')->assertForbidden();
        $this->get('/admin')->assertDontSee(route('admin.reply-templates.index'), false);
        $inquiry = ContactMessage::factory()->create();
        $this->get("/admin/contact-messages/{$inquiry->id}")->assertSee($template->name);

        // 只能查看设置：只读，不能新增、修改、删除
        $this->actingAs(Admin::factory()->withPermissions(['settings.view'])->create(), 'admin');
        $this->get('/admin/reply-templates')->assertOk()->assertDontSee('新增模板')->assertSee('title="查看"', false);
        $this->get("/admin/reply-templates/{$template->id}/edit")->assertOk()->assertSee('只读：')->assertDontSee('删除模板');
        $this->get('/admin/reply-templates/create')->assertForbidden();
        $this->post('/admin/reply-templates', ['name' => 'x', 'subject' => 'x', 'body' => 'x'])->assertForbidden();
        $this->put("/admin/reply-templates/{$template->id}", ['name' => 'x', 'subject' => 'x', 'body' => 'x'])->assertForbidden();
        $this->delete("/admin/reply-templates/{$template->id}")->assertForbidden();
        $this->assertModelExists($template);

        $this->actingAs(Admin::factory()->withPermissions(['settings.update'])->create(), 'admin');
        $this->get('/admin/reply-templates/create')->assertOk();
        $this->delete("/admin/reply-templates/{$template->id}")->assertRedirect();
        $this->assertModelMissing($template);
    }
}
