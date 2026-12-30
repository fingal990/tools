<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * 登录页预填账号密码只在本地开发环境生效。
 */
class LoginPrefillTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.admin_login_prefill' => ['email' => 'dev@example.com', 'password' => 'dev-pass-123']]);
    }

    public function test_the_login_form_is_prefilled_locally(): void
    {
        $this->app['env'] = 'local';

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('value="dev@example.com"', false)
            ->assertSee('value="dev-pass-123"', false)
            ->assertSee('本地测试网站');
    }

    public function test_the_login_form_is_empty_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/admin/login')
            ->assertOk()
            ->assertDontSee('dev@example.com')
            ->assertDontSee('dev-pass-123')
            ->assertDontSee('本地测试网站');
    }
}
