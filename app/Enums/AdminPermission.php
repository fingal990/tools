<?php

namespace App\Enums;

/**
 * 后台权限目录：值是「模块.动作」。角色（admin_roles.permissions）保存这些值，策略按它们检查。
 * 新增模块时：在这里加权限 → MODULES 里登记 → 对应的 Policy → Navigation → RolesTest。
 */
enum AdminPermission: string
{
    // 订单、顾客、询盘、报价单
    case OrdersView = 'orders.view';
    case OrdersCreate = 'orders.create';
    case OrdersShip = 'orders.ship';
    case OrdersComplete = 'orders.complete';
    case OrdersCancel = 'orders.cancel';
    case OrdersRefund = 'orders.refund';
    case OrdersExport = 'orders.export';
    case OrdersConfirmPayment = 'orders.confirm_payment';
    case OrdersRecordPayment = 'orders.record_payment';
    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';
    case CustomersPasswordReset = 'customers.password_reset';
    case ContactMessagesView = 'contact_messages.view';
    case ContactMessagesUpdate = 'contact_messages.update';
    case ContactMessagesDelete = 'contact_messages.delete';
    case ContactMessagesExport = 'contact_messages.export';
    case QuotesView = 'quotes.view';
    case QuotesUpdate = 'quotes.update';
    case QuotesDelete = 'quotes.delete';
    case QuotesExport = 'quotes.export';

    // 商品、分类、品牌、商品评价
    case ProductsView = 'products.view';
    case ProductsCreate = 'products.create';
    case ProductsUpdate = 'products.update';
    case ProductsDelete = 'products.delete';
    case ProductsImport = 'products.import';
    case ProductsExport = 'products.export';
    case CategoriesView = 'categories.view';
    case CategoriesCreate = 'categories.create';
    case CategoriesUpdate = 'categories.update';
    case CategoriesDelete = 'categories.delete';
    case BrandsView = 'brands.view';
    case BrandsCreate = 'brands.create';
    case BrandsUpdate = 'brands.update';
    case BrandsDelete = 'brands.delete';
    case ReviewsView = 'reviews.view';
    case ReviewsDelete = 'reviews.delete';
    case ReviewsModerate = 'reviews.moderate';

    // 优惠券与促销
    case CouponsView = 'coupons.view';
    case CouponsCreate = 'coupons.create';
    case CouponsUpdate = 'coupons.update';
    case CouponsDelete = 'coupons.delete';

    // 运费区域、税率
    case ShippingZonesView = 'shipping_zones.view';
    case ShippingZonesCreate = 'shipping_zones.create';
    case ShippingZonesUpdate = 'shipping_zones.update';
    case ShippingZonesDelete = 'shipping_zones.delete';
    case TaxRatesView = 'tax_rates.view';
    case TaxRatesCreate = 'tax_rates.create';
    case TaxRatesUpdate = 'tax_rates.update';
    case TaxRatesDelete = 'tax_rates.delete';

    // 网站内容：文件、页面、博客、轮播图、工程案例、导航菜单
    case MediaView = 'media.view';
    case MediaUpdate = 'media.update';
    case MediaDelete = 'media.delete';
    case MediaUpload = 'media.upload';
    case PagesView = 'pages.view';
    case PagesCreate = 'pages.create';
    case PagesUpdate = 'pages.update';
    case PagesDelete = 'pages.delete';
    case BlogPostsView = 'blog_posts.view';
    case BlogPostsCreate = 'blog_posts.create';
    case BlogPostsUpdate = 'blog_posts.update';
    case BlogPostsDelete = 'blog_posts.delete';
    case BlogCategoriesView = 'blog_categories.view';
    case BlogCategoriesCreate = 'blog_categories.create';
    case BlogCategoriesUpdate = 'blog_categories.update';
    case BlogCategoriesDelete = 'blog_categories.delete';
    case BannersView = 'banners.view';
    case BannersCreate = 'banners.create';
    case BannersUpdate = 'banners.update';
    case BannersDelete = 'banners.delete';
    case ProjectCasesView = 'project_cases.view';
    case ProjectCasesCreate = 'project_cases.create';
    case ProjectCasesUpdate = 'project_cases.update';
    case ProjectCasesDelete = 'project_cases.delete';
    case MenusView = 'menus.view';
    case MenusUpdate = 'menus.update';

    // 销售报表、访问统计
    case ReportsView = 'reports.view';
    case StatisticsView = 'statistics.view';
    case StatisticsExport = 'statistics.export';

    // 店铺设置、支付方式、管理员账号、角色
    case SettingsView = 'settings.view';
    case SettingsUpdate = 'settings.update';
    case PaymentsView = 'payments.view';
    case PaymentsUpdate = 'payments.update';
    case AdminsView = 'admins.view';
    case AdminsCreate = 'admins.create';
    case AdminsUpdate = 'admins.update';
    case AdminsDelete = 'admins.delete';
    case AdminsResetTwoFactor = 'admins.reset_2fa';
    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';

    /**
     * 权限表的列（增删改查）。其余动作是特殊操作。
     */
    public const CRUD = ['view', 'create', 'update', 'delete'];

    /**
     * 分组 => [模块 => 模块名]，权限表按这个顺序显示。分组和顺序与后台菜单（Navigation）一致。
     */
    public const MODULES = [
        '工作台' => ['reports' => '销售报表', 'statistics' => '访问统计'],
        '待处理' => ['orders' => '订单', 'quotes' => '报价单', 'contact_messages' => '询盘管理', 'reviews' => '商品评价'],
        '商品' => ['products' => '商品', 'categories' => '分类与参数模板', 'brands' => '品牌'],
        '客户与营销' => ['customers' => '顾客', 'coupons' => '优惠券与促销'],
        '网站内容' => ['banners' => '首页轮播图', 'project_cases' => '工程案例', 'pages' => '页面', 'blog_posts' => '博客文章', 'blog_categories' => '博客分类', 'menus' => '导航菜单', 'media' => '文件管理器'],
        '设置' => ['settings' => '店铺设置', 'payments' => '支付方式'],
        '高级设置' => ['shipping_zones' => '运费区域', 'tax_rates' => '税率', 'admins' => '管理员账号', 'roles' => '角色与权限'],
    ];

    public function module(): string
    {
        return explode('.', $this->value, 2)[0];
    }

    public function action(): string
    {
        return explode('.', $this->value, 2)[1];
    }

    public function isCrud(): bool
    {
        return in_array($this->action(), self::CRUD, true);
    }

    /**
     * 动作名，例如「查看」「发货」。
     */
    public function label(): string
    {
        return match ($this->action()) {
            'view' => '查看',
            'create' => match ($this) {
                self::OrdersCreate => '新增（后台开单、改单）',
                default => '新增',
            },
            'update' => match ($this) {
                self::MediaUpdate => '编辑（重命名、移动、文件夹）',
                self::ContactMessagesUpdate => '编辑（状态、跟进、指派、回复客户）',
                self::QuotesUpdate => '编辑（状态、跟进、指派、回复客户）',
                self::CustomersUpdate => '编辑（资料、停用）',
                self::PaymentsUpdate => '编辑（开关、密钥、测试）',
                default => '编辑',
            },
            'delete' => '删除',
            'ship' => '发货',
            'complete' => '完成',
            'cancel' => '取消',
            'refund' => '退款',
            'confirm_payment' => '确认收款（银行转账）',
            'record_payment' => '登记收款（订金、尾款）',
            'export' => '导出 CSV',
            'import' => '导入 CSV',
            'password_reset' => '发送重置密码邮件',
            'moderate' => '审核',
            'upload' => '上传',
            'reset_2fa' => '重置两步验证',
        };
    }

    /**
     * 「商品 · 新增」这种完整说明。
     */
    public function fullLabel(): string
    {
        return self::moduleLabel($this->module()).' · '.$this->label();
    }

    public static function moduleLabel(string $module): string
    {
        foreach (self::MODULES as $modules) {
            if (isset($modules[$module])) {
                return $modules[$module];
            }
        }

        return $module;
    }

    public static function for(string $module, string $action): ?self
    {
        return self::tryFrom("{$module}.{$action}");
    }

    /**
     * 某个模块的全部权限。
     *
     * @return list<self>
     */
    public static function ofModule(string $module): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->module() === $module));
    }

    /**
     * 权限表的数据：分组 → 模块 → 增删改查和特殊操作。
     *
     * @return list<array{title: string, modules: list<array{key: string, label: string, crud: array<string, string|null>, extra: list<array{value: string, label: string}>}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::MODULES as $title => $modules) {
            $rows = [];

            foreach ($modules as $key => $label) {
                $permissions = self::ofModule($key);
                $crud = [];

                foreach (self::CRUD as $action) {
                    $crud[$action] = self::for($key, $action)?->value;
                }

                $rows[] = [
                    'key' => $key,
                    'label' => $label,
                    'crud' => $crud,
                    'extra' => array_values(array_map(
                        fn (self $p) => ['value' => $p->value, 'label' => $p->label()],
                        array_filter($permissions, fn (self $p) => ! $p->isCrud()),
                    )),
                ];
            }

            $groups[] = ['title' => $title, 'modules' => $rows];
        }

        return $groups;
    }

    /**
     * 补齐依赖：同一模块里有任何权限时自动带上「查看」。去掉重复和未知值。
     *
     * @param  iterable<string|self>  $permissions
     * @return list<string>
     */
    public static function normalize(iterable $permissions): array
    {
        $result = [];

        foreach ($permissions as $permission) {
            $permission = $permission instanceof self ? $permission : self::tryFrom((string) $permission);

            if ($permission === null) {
                continue;
            }

            $result[$permission->value] = true;
            $view = self::for($permission->module(), 'view');

            if ($view) {
                $result[$view->value] = true;
            }
        }

        // 按目录顺序保存，方便比较和阅读
        return array_values(array_filter(array_map(fn (self $p) => $p->value, self::cases()), fn (string $v) => isset($result[$v])));
    }

    /**
     * @param  list<string>  $modules
     * @return list<string>
     */
    public static function valuesOfModules(array $modules): array
    {
        return array_values(array_map(fn (self $p) => $p->value, array_filter(self::cases(), fn (self $p) => in_array($p->module(), $modules, true))));
    }
}
