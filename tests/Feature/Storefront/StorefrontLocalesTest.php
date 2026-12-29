<?php

namespace Tests\Feature\Storefront;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontLocalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_only_by_default(): void
    {
        $this->assertSame(['en'], Locales::storefront());
        $this->assertFalse(Locales::chineseEnabled());

        $this->get('/')->assertOk()->assertDontSee('locale-switcher', false)->assertDontSee('中文');

        $this->post('/locale', ['locale' => 'zh_CN'])->assertRedirect();
        $this->assertNull(session('locale'));

        // A Chinese locale left in an old session is ignored.
        $this->withSession(['locale' => 'zh_CN'])->get('/')->assertSee('<html lang="en">', false);
    }

    public function test_chinese_can_be_switched_back_on(): void
    {
        $this->enableChineseStorefront();

        $this->get('/')->assertSee('locale-switcher', false)->assertSee('中文');

        $this->post('/locale', ['locale' => 'zh_CN'])->assertRedirect();
        $this->assertSame('zh_CN', session('locale'));
        $this->get('/')->assertSee('<html lang="zh-CN">', false);
    }

    public function test_unknown_locales_in_config_are_dropped(): void
    {
        config(['shop.storefront_locales' => ['fr', 'zh_CN']]);

        $this->assertSame(['zh_CN'], Locales::storefront());

        config(['shop.storefront_locales' => []]);

        $this->assertSame(['en'], Locales::storefront());
    }

    public function test_admin_forms_hide_but_keep_chinese_fields(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Owner)->create(), 'admin');
        $product = Product::factory()->create(['name_zh' => '旧中文名']);

        // The Chinese input is still submitted (hidden), so saving does not wipe it.
        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('name="name_zh"', false)
            ->assertSee('value="旧中文名"', false)
            ->assertDontSee('基本信息（中英双语）');

        $this->enableChineseStorefront();

        $this->get(route('admin.products.edit', $product))->assertSee('基本信息（中英双语）');
    }
}
