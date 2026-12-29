<?php

namespace Tests\Feature\Pages;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPageLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
    }

    public function test_layout_fields_are_saved(): void
    {
        $this->get('/admin/pages/create')->assertOk()->assertSee('页脚分栏')->assertSee('在顶部导航显示')->assertSee('联系我们（带留言表单）');

        $this->post('/admin/pages', [
            'title' => 'Contact Us', 'content' => '<p>Hi</p>', 'is_published' => '1', 'show_in_footer' => '1',
            'footer_group' => 'company', 'show_in_header' => '1', 'template' => 'contact',
        ])->assertSessionHasNoErrors();

        $page = Page::query()->sole();
        $this->assertSame('company', $page->footer_group);
        $this->assertTrue($page->show_in_header);
        $this->assertTrue($page->isContact());

        $this->get('/admin/pages')->assertSee('关于我们')->assertSee('留言表单');
        $this->get("/admin/pages/{$page->id}/edit")->assertOk();
    }

    public function test_missing_fields_keep_their_values(): void
    {
        $page = Page::factory()->create(['footer_group' => 'legal', 'template' => 'contact', 'show_in_header' => true]);

        $this->put("/admin/pages/{$page->id}", ['title' => 'Renamed', 'content' => '<p>x</p>', 'slug' => $page->slug])->assertSessionHasNoErrors();

        $page->refresh();
        $this->assertSame('legal', $page->footer_group);
        $this->assertSame('contact', $page->template);
        $this->assertTrue($page->show_in_header);

        $this->post('/admin/pages', ['title' => 'New', 'content' => '<p>x</p>'])->assertSessionHasNoErrors();
        $new = Page::query()->where('title', 'New')->sole();
        $this->assertSame('service', $new->footer_group);
        $this->assertSame('default', $new->template);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->post('/admin/pages', ['title' => 'X', 'content' => '<p>x</p>', 'footer_group' => 'sidebar', 'template' => 'landing'])
            ->assertSessionHasErrors(['footer_group', 'template']);
    }

    public function test_the_header_toggle(): void
    {
        $page = Page::factory()->create();

        $this->patchJson("/admin/pages/{$page->id}/toggle", ['field' => 'show_in_header', 'value' => true])->assertOk();
        $this->assertTrue($page->fresh()->show_in_header);

        $this->actingAs(Admin::factory()->withPermissions(['pages.view'])->create(), 'admin');
        $this->patchJson("/admin/pages/{$page->id}/toggle", ['field' => 'show_in_header', 'value' => false])->assertForbidden();
        $this->put("/admin/pages/{$page->id}", ['title' => 'x', 'content' => 'y', 'footer_group' => 'legal'])->assertForbidden();
        $this->get("/admin/pages/{$page->id}/edit")->assertOk()->assertSee('只读');
        $this->assertTrue($page->fresh()->show_in_header);
    }
}
