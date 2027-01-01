<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\ReviewStatus;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ProductReview;
use App\Support\Admin\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 后台菜单按日常工作分组；「高级设置」默认收起，打开其中一页时展开。
 */
class NavigationTest extends TestCase
{
    use RefreshDatabase;

    private const GROUPS = ['工作台', '待处理', '商品', '客户与营销', '网站内容', '设置', '高级设置'];

    public function test_owners_see_the_task_based_groups_in_order(): void
    {
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin')->get('/admin')->assertOk()->assertSeeInOrder(self::GROUPS);

        $groups = app(Navigation::class)->groups($owner);
        $this->assertSame(self::GROUPS, array_column($groups, 'title'));
        $this->assertSame(['订单管理', '报价单', '询盘管理', '商品评价'], array_column($groups[1]['items'], 'label'));
        $this->assertSame(['运费区域', '税率', '管理员账号', '角色与权限'], array_column($groups[6]['items'], 'label'));
        $this->assertSame(['店铺设置', '支付方式', '回复模板'], array_column($groups[5]['items'], 'label'));
        $this->assertSame(26, count(array_merge(...array_column($groups, 'items'))));
    }

    public function test_the_permission_table_uses_the_same_groups(): void
    {
        $this->assertSame(self::GROUPS, array_keys(AdminPermission::MODULES));
    }

    public function test_advanced_settings_are_collapsed_until_one_of_its_pages_is_open(): void
    {
        $owner = Admin::factory()->create();
        $this->actingAs($owner, 'admin');

        $this->get('/admin/orders')->assertOk()->assertSee('aria-controls="adm-nav-advanced"', false)
            ->assertSee('id="adm-nav-advanced"', false);
        $advanced = collect(app(Navigation::class)->groups($owner))->firstWhere('key', 'advanced');
        $this->assertTrue($advanced['collapsible']);
        $this->assertFalse($advanced['open']);

        $this->get('/admin/tax-rates')->assertOk();
        $advanced = collect(app(Navigation::class)->groups($owner))->firstWhere('key', 'advanced');
        $this->assertTrue($advanced['open']);
        $this->assertTrue(collect($advanced['items'])->firstWhere('label', '税率')['active']);
    }

    public function test_fulfillment_staff_do_not_see_advanced_settings(): void
    {
        $staff = Admin::factory()->role(RolePreset::Fulfillment)->create();

        $titles = array_column(app(Navigation::class)->groups($staff), 'title');
        $this->assertContains('待处理', $titles);
        $this->assertNotContains('高级设置', $titles);
        $this->actingAs($staff, 'admin')->get('/admin')->assertOk()->assertDontSee('高级设置');
    }

    public function test_to_do_items_keep_their_counts(): void
    {
        ProductReview::factory()->count(3)->create(['status' => ReviewStatus::Pending]);
        $owner = Admin::factory()->create();

        $inbox = collect(app(Navigation::class)->groups($owner))->firstWhere('key', 'inbox');
        $this->assertSame(3, collect($inbox['items'])->firstWhere('label', '商品评价')['badge']);
    }
}
