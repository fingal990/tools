<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\ProductReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 空列表告诉第一次用的管理员下一步做什么：能新建的列表给「添加第一个…」按钮，
 * 记录来自顾客的列表说明记录从哪里来。
 */
class ListEmptyStatesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function creatableLists(): iterable
    {
        yield 'customers' => ['/admin/customers', '还没有客户', '添加第一个客户', 'admin.customers.create'];
        yield 'categories' => ['/admin/categories', '还没有分类', '添加第一个分类', 'admin.categories.create'];
        yield 'brands' => ['/admin/brands', '还没有品牌', '添加第一个品牌', 'admin.brands.create'];
        yield 'coupons' => ['/admin/coupons', '还没有优惠活动', '添加第一个优惠活动', 'admin.coupons.create'];
        yield 'banners' => ['/admin/banners', '还没有轮播图', '添加第一个轮播图', 'admin.banners.create'];
        yield 'project cases' => ['/admin/project-cases', '还没有工程案例', '添加第一个案例', 'admin.project-cases.create'];
        yield 'pages' => ['/admin/pages', '还没有页面', '添加第一个页面', 'admin.pages.create'];
        yield 'blog posts' => ['/admin/blog-posts', '还没有文章', '写第一篇文章', 'admin.blog-posts.create'];
        yield 'blog categories' => ['/admin/blog-categories', '还没有博客分类', '添加第一个博客分类', 'admin.blog-categories.create'];
        yield 'shipping zones' => ['/admin/shipping-zones', '还没有运费区域', '添加第一个运费区域', 'admin.shipping-zones.create'];
    }

    #[DataProvider('creatableLists')]
    public function test_an_empty_list_links_to_the_create_page(string $url, string $empty, string $button, string $createRoute): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $html = $this->get($url)->assertOk()->assertSee($empty)->getContent();

        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(route($createRoute), '#').'"[^>]*>(?:(?!</a>).)*'.preg_quote($button, '#').'\s*</a>#su',
            $html,
            "{$url} should link 「{$button}」 to the create page",
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function customerLists(): iterable
    {
        yield 'orders' => ['/admin/orders', '还没有订单', '顾客在网站结账后，订单会出现在这里。'];
        yield 'quotes' => ['/admin/quotes', '还没有报价单', '顾客在前台在线报价页生成报价单后会出现在这里。'];
        yield 'inquiries' => ['/admin/contact-messages', '还没有询盘', '顾客在商品页、联系页或悬浮客服提交后会出现在这里。'];
        yield 'reviews' => ['/admin/reviews', '还没有评价', '顾客登录后在商品页提交评价'];
    }

    #[DataProvider('customerLists')]
    public function test_lists_filled_by_customers_say_where_records_come_from(string $url, string $empty, string $hint): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->get($url)->assertOk()->assertSee($empty)->assertSee($hint)->assertDontSee('添加第一个');

        $this->get($url.'?q=zzz')->assertOk()->assertSee('没有符合条件的记录')->assertSee('清除筛选')->assertDontSee($hint);
    }

    public function test_the_first_step_button_needs_the_create_permission(): void
    {
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::BrandsView, AdminPermission::CouponsView])->create(), 'admin');

        $this->get('/admin/brands')->assertOk()->assertSee('还没有品牌')->assertDontSee('添加第一个品牌');
        $this->get('/admin/coupons')->assertOk()->assertSee('还没有优惠活动')->assertDontSee('添加第一个优惠活动');
    }

    public function test_reviews_say_when_only_the_pending_tab_is_empty(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        ProductReview::factory()->approved()->create();

        $this->get('/admin/reviews')->assertOk()->assertSee('没有待审核的评价')->assertDontSee('还没有评价');
    }
}
