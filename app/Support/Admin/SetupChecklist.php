<?php

namespace App\Support\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Page;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Payments\PaymentGatewayManager;
use App\Support\StoreSettings;

/**
 * 仪表盘的「开店清单」：新店上线前要做的事，做完自动打勾。
 * 每一步只给能打开目标页面的管理员看。标题和提示里不要写别的模块的名字（商品管理、店铺设置等），
 * 权限测试靠这些名字检查仪表盘有没有露出看不到的模块。
 */
class SetupChecklist
{
    public function __construct(
        private StoreSettings $settings,
        private PaymentGatewayManager $payments,
        private MailDiagnostics $mail,
    ) {}

    /**
     * @return list<array{key: string, title: string, hint: string, done: bool, url: string}>
     */
    public function steps(Admin $admin): array
    {
        $settingsView = $admin->hasPermission(AdminPermission::SettingsView);
        $filled = fn (string ...$keys): bool => collect($keys)->every(fn (string $key) => filled($this->settings->get($key)));

        // allowed：能打开目标页面；done 只对能看到的步骤才查询。
        $table = [
            [
                'key' => 'store_basics',
                'title' => '填写店铺名称和联系方式',
                'hint' => '店铺名称、联系邮箱和电话会显示在网站上和报价单里，顾客靠它们联系你。',
                'allowed' => $settingsView,
                'done' => fn () => $filled('store_name', 'contact_email', 'phone'),
                'url' => route('admin.settings.edit', ['tab' => 'basic']),
            ],
            [
                'key' => 'logo',
                'title' => '上传网站 Logo',
                'hint' => 'Logo 显示在网站顶部和页脚，还没上传时只显示店铺名称。',
                'allowed' => $settingsView,
                'done' => fn () => $filled('site_logo'),
                'url' => route('admin.settings.edit', ['tab' => 'brand']),
            ],
            [
                'key' => 'payment',
                'title' => '开通收款方式',
                'hint' => '至少开启一种（Stripe、PayPal 或银行转账），顾客才能在网站上付款。',
                'allowed' => $admin->can('viewAny', PaymentMethod::class),
                // 「测试付款」不收真钱，不算开通
                'done' => fn () => array_diff_key($this->payments->available(), ['fake' => true]) !== [],
                'url' => route('admin.payments.index'),
            ],
            [
                'key' => 'shipping',
                'title' => '设置运费区域',
                'hint' => '按收货国家设置运费，没有设置运费的国家，顾客没法结账。',
                'allowed' => $admin->can('viewAny', ShippingZone::class),
                // 区域里要有启用的运费方式，结账页才算得出运费
                'done' => fn () => ShippingZone::query()->whereHas('methods', fn ($query) => $query->where('is_active', true))->exists(),
                'url' => route('admin.shipping-zones.index'),
            ],
            [
                'key' => 'category',
                'title' => '创建商品分类',
                'hint' => '先建好分类（比如室内屏、户外屏），商品才好归类，顾客也更容易找到。',
                'allowed' => $admin->can('viewAny', Category::class),
                'done' => fn () => Category::query()->exists(),
                'url' => route('admin.categories.index'),
            ],
            [
                'key' => 'product',
                'title' => '上架第一个商品',
                'hint' => '填好图片、价格和参数并设为在售，顾客就能在网站上看到它。',
                'allowed' => $admin->can('viewAny', Product::class),
                'done' => fn () => Product::query()->active()->exists(),
                'url' => $admin->can('create', Product::class) ? route('admin.products.create') : route('admin.products.index'),
            ],
            [
                'key' => 'banner',
                'title' => '设置首页大图',
                'hint' => '顾客打开网站第一眼看到的是首页顶部的大图，建议放产品或工厂的照片。',
                'allowed' => $admin->can('viewAny', Banner::class),
                'done' => fn () => Banner::query()->showing()->exists() || $filled('home_hero_image'),
                'url' => route('admin.banners.index'),
            ],
            [
                'key' => 'pages',
                'title' => '发布「关于我们」和「联系我们」页面',
                'hint' => '顾客通过这两个页面了解公司、给你留言；可以一键生成模板，改好后发布。',
                'allowed' => $admin->can('viewAny', Page::class),
                // 前台认「联系我们」看模板（带留言表单），不看网址别名
                'done' => fn () => Page::query()->published()->where('slug', Page::ABOUT)->exists()
                    && Page::query()->published()->where('template', 'contact')->exists(),
                'url' => route('admin.pages.index'),
            ],
            [
                'key' => 'mail',
                'title' => '配置邮件发送',
                'hint' => '邮件发送要由技术人员在服务器上配置，配好后可以在这里发测试邮件。',
                'allowed' => $settingsView,
                'done' => fn () => $this->mail->mailer()['delivers'],
                'url' => route('admin.settings.edit', ['tab' => 'mail']),
            ],
            [
                'key' => 'two_factor',
                'title' => '开启两步验证',
                'hint' => '登录时除了密码，还要输入手机验证器 App 里的验证码，别人拿到密码也登不进来。',
                'allowed' => true,
                'done' => fn () => $admin->hasTwoFactorEnabled(),
                'url' => route('admin.profile.edit'),
            ],
        ];

        $steps = [];

        foreach ($table as $step) {
            if ($step['allowed']) {
                $steps[] = ['key' => $step['key'], 'title' => $step['title'], 'hint' => $step['hint'], 'done' => $step['done'](), 'url' => $step['url']];
            }
        }

        return $steps;
    }
}
