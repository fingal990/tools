<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 校验提示的语言：后台（zh_CN）显示 lang/zh_CN/validation.php 的中文，字段名用表单上的中文名称；
 * 英文前台继续显示 Laravel 自带的英文提示。
 */
class ValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_form_errors_are_chinese_and_use_the_form_labels(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->from('/admin/pages/create')
            ->post('/admin/pages', ['title' => '', 'content' => '<p>About</p>', 'slug' => 'a b'])
            ->assertRedirect('/admin/pages/create');

        $this->get('/admin/pages/create')
            ->assertOk()
            ->assertSee('网址名称只能包含字母、数字、- 和 _，不能有空格或其他符号。')
            ->assertSee('英文标题不能为空。')
            ->assertDontSee('field must')
            ->assertDontSee('field is required');
    }

    public function test_the_english_storefront_keeps_the_english_messages(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->from('/register')
            ->post('/register', ['name' => 'Someone', 'email' => 'taken@example.com', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'])
            ->assertRedirect('/register');

        $this->get('/register')
            ->assertOk()
            ->assertSee('The email has already been taken.')
            ->assertDontSee('已经被使用');
    }
}
