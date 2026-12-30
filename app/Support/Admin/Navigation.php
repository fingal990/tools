<?php

namespace App\Support\Admin;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\MediaFile;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Page;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProjectCase;
use App\Models\Quote;
use App\Models\Role;
use App\Models\ShippingZone;
use App\Models\SpecTemplate;
use App\Models\TaxRate;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * 后台菜单：侧栏和 ⌘K 命令面板都从这里读取。
 * 只返回当前管理员有权限、且路由已经存在的菜单项。
 */
class Navigation
{
    /**
     * @return list<array{title: string, items: list<array{label: string, icon: string, url: string, active: bool, badge: int}>}>
     */
    public function groups(Admin $admin): array
    {
        $groups = [];

        foreach ($this->definition() as $title => $items) {
            $visible = [];

            foreach ($items as $item) {
                if (! Route::has($item['route']) || ! ($item['can'])($admin)) {
                    continue;
                }

                $visible[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'url' => route($item['route']),
                    'active' => request()->routeIs($item['active']),
                    'badge' => isset($item['badge']) ? (int) ($item['badge'])() : 0,
                ];
            }

            if ($visible !== []) {
                $groups[] = ['title' => $title, 'items' => $visible];
            }
        }

        return $groups;
    }

    /**
     * @return array<string, list<array{label: string, icon: string, route: string, active: string, can: Closure(Admin): bool, badge?: Closure(): int}>>
     */
    private function definition(): array
    {
        $can = fn (string $ability, string $model): Closure => fn (Admin $admin): bool => $admin->can($ability, $model);
        $has = fn (AdminPermission $permission): Closure => fn (Admin $admin): bool => $admin->hasPermission($permission);

        return [
            '工作台' => [
                ['label' => '仪表盘', 'icon' => 'home', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'can' => fn (): bool => true],
            ],
            '销售管理' => [
                [
                    'label' => '订单管理', 'icon' => 'cart', 'route' => 'admin.orders.index', 'active' => 'admin.orders.*', 'can' => $can('viewAny', Order::class),
                    'badge' => fn (): int => Order::query()->where('status', OrderStatus::Paid)->count(),
                ],
                [
                    'label' => '报价单', 'icon' => 'receipt', 'route' => 'admin.quotes.index', 'active' => 'admin.quotes.*', 'can' => $can('viewAny', Quote::class),
                    'badge' => fn (): int => Quote::query()->awaitingReply()->count(),
                ],
                ['label' => '客户管理', 'icon' => 'users', 'route' => 'admin.customers.index', 'active' => 'admin.customers.*', 'can' => $can('viewAny', User::class)],
                [
                    'label' => '询盘管理', 'icon' => 'mail', 'route' => 'admin.contact-messages.index', 'active' => 'admin.contact-messages.*', 'can' => $can('viewAny', ContactMessage::class),
                    'badge' => fn (): int => ContactMessage::query()->awaitingReply()->count(),
                ],
            ],
            '商品目录' => [
                ['label' => '商品管理', 'icon' => 'bag', 'route' => 'admin.products.index', 'active' => 'admin.products.*', 'can' => $can('viewAny', Product::class)],
                ['label' => '分类管理', 'icon' => 'folder', 'route' => 'admin.categories.index', 'active' => 'admin.categories.*', 'can' => $can('viewAny', Category::class)],
                ['label' => '参数模板', 'icon' => 'adjustments', 'route' => 'admin.spec-templates.index', 'active' => 'admin.spec-templates.*', 'can' => $can('viewAny', SpecTemplate::class)],
                ['label' => '品牌管理', 'icon' => 'tag', 'route' => 'admin.brands.index', 'active' => 'admin.brands.*', 'can' => $can('viewAny', Brand::class)],
                [
                    'label' => '商品评价', 'icon' => 'star', 'route' => 'admin.reviews.index', 'active' => 'admin.reviews.*', 'can' => $can('viewAny', ProductReview::class),
                    'badge' => fn (): int => ProductReview::query()->where('status', ReviewStatus::Pending)->count(),
                ],
            ],
            '营销推广' => [
                ['label' => '优惠券与促销', 'icon' => 'ticket', 'route' => 'admin.coupons.index', 'active' => 'admin.coupons.*', 'can' => $can('viewAny', Coupon::class)],
            ],
            '物流与税率' => [
                ['label' => '运费区域', 'icon' => 'truck', 'route' => 'admin.shipping-zones.index', 'active' => 'admin.shipping-zones.*', 'can' => $can('viewAny', ShippingZone::class)],
                ['label' => '税率', 'icon' => 'receipt', 'route' => 'admin.tax-rates.index', 'active' => 'admin.tax-rates.*', 'can' => $can('viewAny', TaxRate::class)],
            ],
            '内容管理' => [
                ['label' => '文件管理器', 'icon' => 'photo', 'route' => 'admin.media.index', 'active' => 'admin.media.*', 'can' => $can('viewAny', MediaFile::class)],
                ['label' => '首页轮播图', 'icon' => 'layers', 'route' => 'admin.banners.index', 'active' => 'admin.banners.*', 'can' => $can('viewAny', Banner::class)],
                ['label' => '工程案例', 'icon' => 'grid', 'route' => 'admin.project-cases.index', 'active' => 'admin.project-cases.*', 'can' => $can('viewAny', ProjectCase::class)],
                ['label' => '导航菜单', 'icon' => 'list', 'route' => 'admin.menu.edit', 'active' => 'admin.menu.*', 'can' => $can('viewAny', MenuItem::class)],
                ['label' => '页面管理', 'icon' => 'doc', 'route' => 'admin.pages.index', 'active' => 'admin.pages.*', 'can' => $can('viewAny', Page::class)],
                ['label' => '博客文章', 'icon' => 'pencil', 'route' => 'admin.blog-posts.index', 'active' => 'admin.blog-posts.*', 'can' => $can('viewAny', BlogPost::class)],
                ['label' => '博客分类', 'icon' => 'folder-open', 'route' => 'admin.blog-categories.index', 'active' => 'admin.blog-categories.*', 'can' => $can('viewAny', BlogCategory::class)],
            ],
            '报表' => [
                ['label' => '访问统计', 'icon' => 'chart', 'route' => 'admin.statistics.index', 'active' => 'admin.statistics.*', 'can' => $has(AdminPermission::StatisticsView)],
            ],
            '系统设置' => [
                ['label' => '店铺设置', 'icon' => 'cog', 'route' => 'admin.settings.edit', 'active' => 'admin.settings.*', 'can' => $has(AdminPermission::SettingsView)],
                ['label' => '支付方式', 'icon' => 'money', 'route' => 'admin.payments.index', 'active' => 'admin.payments.*', 'can' => $can('viewAny', PaymentMethod::class)],
                ['label' => '管理员账号', 'icon' => 'users', 'route' => 'admin.admins.index', 'active' => 'admin.admins.*', 'can' => $can('viewAny', Admin::class)],
                ['label' => '角色与权限', 'icon' => 'shield', 'route' => 'admin.roles.index', 'active' => 'admin.roles.*', 'can' => $can('viewAny', Role::class)],
            ],
        ];
    }
}
