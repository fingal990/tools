<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Page;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Payments\PaymentGatewayManager;
use App\Payments\PaymentSettings;
use App\Services\Admin\TwoFactorAuthentication;
use App\Support\Admin\SetupChecklist;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 仪表盘的开店清单：全新安装时全部没做，做完自动打勾，按目标页面的权限显示，全部做完就不显示。
 */
class SetupChecklistTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['store_basics', 'logo', 'payment', 'shipping', 'category', 'product', 'banner', 'pages', 'mail', 'two_factor'];

    protected function setUp(): void
    {
        parent::setUp();

        // 全新安装：没有任何支付密钥。测试付款打开着，它不收真钱，不算开通收款。
        config(['payments.stripe.secret_key' => null, 'payments.stripe.webhook_secret' => null, 'payments.paypal.client_id' => null, 'payments.paypal.client_secret' => null, 'payments.fake' => true]);
        $this->app->forgetInstance(PaymentSettings::class);
        app(PaymentSettings::class)->apply();
    }

    /**
     * @return array<string, bool> key => done
     */
    private function steps(Admin $admin): array
    {
        return collect(app(SetupChecklist::class)->steps($admin))->pluck('done', 'key')->all();
    }

    public function test_a_fresh_store_has_every_step_open(): void
    {
        $owner = Admin::factory()->create();

        $this->assertArrayHasKey('fake', app(PaymentGatewayManager::class)->available());
        $this->assertSame(array_fill_keys(self::KEYS, false), $this->steps($owner));

        $html = $this->actingAs($owner, 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('开店清单')
            ->assertSee('已完成 0 / 10')
            ->assertSee('去设置')
            ->assertSee(route('admin.shipping-zones.index'), false)
            ->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    public function test_steps_are_ticked_off_as_the_store_is_set_up(): void
    {
        $owner = Admin::factory()->create();

        Category::factory()->create();
        $this->assertTrue($this->steps($owner)['category']);

        // 没有启用的运费方式的区域不算，顾客还是结不了账
        $zone = ShippingZone::factory()->create();
        $method = ShippingMethod::factory()->for($zone, 'zone')->create(['is_active' => false]);
        $this->assertFalse($this->steps($owner)['shipping']);
        $method->update(['is_active' => true]);
        $this->assertTrue($this->steps($owner)['shipping']);

        app(StoreSettings::class)->save(['quote_bank_info' => 'Bank: HSBC Hong Kong']);
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true]);
        $this->assertTrue($this->steps($owner)['payment']);

        // 「联系我们」要用带留言表单的模板，光有这个网址别名不算
        Page::factory()->create(['slug' => Page::ABOUT]);
        $contact = Page::factory()->create(['slug' => Page::CONTACT]);
        $this->assertFalse($this->steps($owner)['pages']);
        $contact->update(['template' => 'contact']);
        $this->assertTrue($this->steps($owner)['pages']);

        $this->actingAs($owner, 'admin')->get('/admin')->assertOk()->assertSee('已完成 4 / 10');
    }

    public function test_staff_only_get_steps_for_pages_they_may_open(): void
    {
        $staff = Admin::factory()->role(RolePreset::Fulfillment)->create();

        $this->assertSame(['two_factor'], array_keys($this->steps($staff)));

        $response = $this->actingAs($staff, 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('开店清单')
            ->assertSee('已完成 0 / 1');

        foreach (['商品管理', '店铺设置', '管理员账号', '营业额', '访问统计', '低库存商品', route('admin.settings.edit'), route('admin.payments.index'), route('admin.shipping-zones.index')] as $hidden) {
            $response->assertDontSee($hidden, false);
        }
    }

    public function test_the_checklist_disappears_once_every_step_is_done(): void
    {
        $admin = Admin::factory()->withPermissions(['categories.view'])->create();
        $admin->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        Category::factory()->create();

        $this->assertSame(['category' => true, 'two_factor' => true], $this->steps($admin));

        $this->actingAs($admin, 'admin')
            ->withSession([TwoFactorAuthentication::SESSION_PASSED => $admin->id])
            ->get('/admin')
            ->assertOk()
            ->assertSee('欢迎回来')
            ->assertDontSee('开店清单')
            ->assertDontSee('adm_setup_hidden');
    }
}
