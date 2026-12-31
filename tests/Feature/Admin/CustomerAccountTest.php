<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\User;
use App\Notifications\CustomerAccountCreated;
use App\Notifications\CustomerInvitation;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * 客户管理：添加（初始密码 / 邀请邮件）、编辑、停用，以及前台的邀请链接。
 */
class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function asManager(): Admin
    {
        $admin = Admin::factory()->role(RolePreset::Manager)->create();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(array $overrides = []): array
    {
        return [
            'name' => 'Omar Haddad',
            'email' => 'Omar@Dubai-AV.example',
            'phone' => '+971 4 555 0100',
            'company' => 'Dubai AV Rentals',
            'country_code' => 'AE',
            'admin_note' => '2027 迪拜展会认识的经销商',
            ...$overrides,
        ];
    }

    /**
     * Captures the invitation token from the faked notification.
     */
    private function invitationUrl(User $user): string
    {
        $url = null;
        Notification::assertSentTo($user, CustomerInvitation::class, function (CustomerInvitation $notification) use ($user, &$url) {
            $url = $notification->url($user);

            return true;
        });

        return $url;
    }

    public function test_staff_add_a_customer_with_an_initial_password(): void
    {
        $this->asManager();

        $this->get('/admin/customers')->assertOk()->assertSee('添加客户');
        $this->get('/admin/customers/create')->assertOk()->assertSee('发送邀请邮件（推荐）')->assertSee('设置初始密码');

        $response = $this->post('/admin/customers', [
            ...$this->profile(),
            'password_mode' => 'password',
            'password' => 'Expo2027pass',
            'password_confirmation' => 'Expo2027pass',
            'send_welcome' => '1',
        ]);

        $customer = User::query()->sole();
        $response->assertRedirect(route('admin.customers.show', $customer))->assertSessionHas('success');

        $this->assertSame('omar@dubai-av.example', $customer->email);
        $this->assertSame(['+971 4 555 0100', 'Dubai AV Rentals', 'AE', '2027 迪拜展会认识的经销商'], [$customer->phone, $customer->company, $customer->country_code, $customer->admin_note]);
        $this->assertTrue(Hash::check('Expo2027pass', $customer->password));
        $this->assertNotNull($customer->email_verified_at);
        $this->assertTrue($customer->isActive());
        $this->assertFalse($customer->hasPendingInvitation());
        Notification::assertSentTo($customer, CustomerAccountCreated::class);
        Notification::assertNotSentTo($customer, CustomerInvitation::class);

        $this->get(route('admin.customers.show', $customer))->assertOk()->assertSee('Dubai AV Rentals')->assertSee('United Arab Emirates')->assertSee('2027 迪拜展会认识的经销商');

        // 前台用初始密码登录；内部备注不出现在前台
        $this->post('/login', ['email' => 'omar@dubai-av.example', 'password' => 'Expo2027pass'])->assertRedirect(route('account.index'));
        $this->assertAuthenticatedAs($customer, 'web');
        $this->get(route('account.index'))->assertOk()->assertDontSee('迪拜展会');
        $this->get(route('account.profile.edit'))->assertOk()->assertDontSee('迪拜展会');
    }

    public function test_the_create_page_reopens_in_the_password_mode_that_was_posted(): void
    {
        $this->asManager();

        // 默认是邀请方式，密码框隐藏
        $html = $this->get('/admin/customers/create')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<form method="POST" action="'.preg_quote(route('admin.customers.store'), '/').'"[^>]*autocomplete="off"[^>]*x-data="\{ mode: &#039;invite&#039; \}"/', $html);
        $this->assertMatchesRegularExpression('/<div x-show="mode === \'password\'"\s+x-cloak/', $html);

        // 密码方式保存失败：回到页面时还是密码方式，密码框直接显示
        $this->from('/admin/customers/create')->post('/admin/customers', [...$this->profile(), 'password_mode' => 'password', 'password' => 'Expo2027pass', 'password_confirmation' => 'other'])
            ->assertRedirect('/admin/customers/create');

        $html = $this->get('/admin/customers/create')->assertOk()->assertSeeText('不一致')->getContent();
        $this->assertStringContainsString('x-data="{ mode: &#039;password&#039; }"', $html);
        $this->assertMatchesRegularExpression('/<input type="radio" name="password_mode" value="password"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/<div x-show="mode === \'password\'"\s+x-cloak/', $html);

        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'password', 'password' => 'Expo2027pass', 'password_confirmation' => 'Expo2027pass'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Expo2027pass', User::query()->sole()->password));
    }

    public function test_the_welcome_email_is_optional_and_never_contains_the_password(): void
    {
        $this->asManager();

        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'password', 'password' => 'Expo2027pass', 'password_confirmation' => 'Expo2027pass', 'send_welcome' => '0']);
        Notification::assertNothingSent();

        $mail = (new CustomerAccountCreated)->toMail(User::query()->sole());
        $this->assertStringNotContainsString('Expo2027pass', implode(' ', [...$mail->introLines, ...$mail->outroLines]));
    }

    public function test_staff_invite_a_customer_who_sets_their_own_password(): void
    {
        $this->asManager();

        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'invite'])->assertSessionHas('success');

        $customer = User::query()->sole();
        $this->assertNull($customer->email_verified_at);
        $this->assertTrue($customer->hasPendingInvitation());
        $this->get('/admin/customers')->assertSee('邀请待接受');

        $url = $this->invitationUrl($customer);
        $this->assertStringStartsWith(url('/account/setup/'), $url);
        $token = basename(parse_url($url, PHP_URL_PATH));

        // 管理员退出，客户打开邀请链接
        auth('admin')->logout();
        $this->get($url)->assertOk()->assertSee('Set up your account')->assertSee('omar@dubai-av.example', false);

        $this->post(route('account.setup.store'), ['token' => $token, 'email' => 'omar@dubai-av.example', 'password' => 'MyOwn2027pw', 'password_confirmation' => 'MyOwn2027pw'])
            ->assertRedirect(route('account.index'));

        $customer->refresh();
        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertTrue(Hash::check('MyOwn2027pw', $customer->password));
        $this->assertNotNull($customer->email_verified_at);
        $this->assertFalse($customer->hasPendingInvitation());

        // 链接只能用一次
        auth('web')->logout();
        $this->post(route('account.setup.store'), ['token' => $token, 'email' => 'omar@dubai-av.example', 'password' => 'Another2027pw', 'password_confirmation' => 'Another2027pw'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('MyOwn2027pw', $customer->fresh()->password));
    }

    public function test_invitation_links_expire_after_seven_days_and_can_be_resent(): void
    {
        $this->asManager();
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'invite']);
        $customer = User::query()->sole();
        $oldToken = basename(parse_url($this->invitationUrl($customer), PHP_URL_PATH));

        $this->travel(8)->days();

        $this->post(route('admin.customers.invite', $customer))->assertSessionHas('success');
        Notification::assertSentToTimes($customer, CustomerInvitation::class, 2);

        auth('admin')->logout();
        $this->post(route('account.setup.store'), ['token' => $oldToken, 'email' => $customer->email, 'password' => 'MyOwn2027pw', 'password_confirmation' => 'MyOwn2027pw'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_an_invitation_link_older_than_seven_days_is_rejected(): void
    {
        $this->asManager();
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'invite']);
        $customer = User::query()->sole();
        $token = basename(parse_url($this->invitationUrl($customer), PHP_URL_PATH));
        auth('admin')->logout();

        $this->travel(6)->days();
        $this->travel(23)->hours();
        $this->post(route('account.setup.store'), ['token' => $token, 'email' => $customer->email, 'password' => 'MyOwn2027pw', 'password_confirmation' => 'MyOwn2027pw'])
            ->assertRedirect(route('account.index'));
    }

    public function test_new_customers_are_checked(): void
    {
        $this->asManager();
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/admin/customers', [...$this->profile(['email' => 'Taken@Example.com']), 'password_mode' => 'invite'])->assertSessionHasErrors('email');
        $this->post('/admin/customers', [...$this->profile(['country_code' => 'XX']), 'password_mode' => 'invite'])->assertSessionHasErrors('country_code');
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'password', 'password' => 'Expo2027pass', 'password_confirmation' => 'other'])->assertSessionHasErrors('password');
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'magic'])->assertSessionHasErrors('password_mode');

        $this->assertSame(1, User::query()->count());
    }

    public function test_staff_edit_a_customer(): void
    {
        $this->asManager();
        $customer = User::factory()->create(['email' => 'old@example.com']);

        $this->get(route('admin.customers.edit', $customer))->assertOk()->assertSee('启用账号');

        $this->put(route('admin.customers.update', $customer), [...$this->profile(['email' => 'old@example.com']), 'is_active' => '1'])
            ->assertRedirect(route('admin.customers.show', $customer));

        $customer->refresh();
        $this->assertSame('Dubai AV Rentals', $customer->company);
        $this->assertNotNull($customer->email_verified_at);
        Notification::assertNothingSent();

        // 换邮箱：需要重新确认
        $this->put(route('admin.customers.update', $customer), [...$this->profile(['email' => 'new@example.com']), 'is_active' => '1'])->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('new@example.com', $customer->email);
        $this->assertNull($customer->email_verified_at);
        Notification::assertSentTo($customer, VerifyEmail::class);
    }

    public function test_disabled_customers_cannot_sign_in_and_are_signed_out(): void
    {
        $customer = User::factory()->create(['email' => 'jane@example.com']);

        // 客户已经登录前台
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'password'])->assertRedirect(route('account.index'));
        $this->get(route('account.index'))->assertOk();

        $admin = $this->asManager();
        $this->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'email' => 'jane@example.com', 'is_active' => '0'])->assertSessionHas('success');
        $this->assertFalse($customer->fresh()->isActive());
        $this->get(route('admin.customers.show', $customer))->assertSee('账号已停用');

        // 下一次前台请求（重新从数据库读取账号）被退出
        Auth::forgetGuards();
        $this->get(route('account.index'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest('web');

        // 不能登录（密码正确时才提示停用）
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'password'])->assertSessionHasErrors(['email' => 'This account has been disabled. Please contact us.']);
        $this->assertGuest('web');

        // 恢复启用后可以登录
        $this->actingAs($admin, 'admin')->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'email' => 'jane@example.com', 'is_active' => '1']);
        $this->post('/login', ['email' => 'jane@example.com', 'password' => 'password'])->assertRedirect(route('account.index'));
        $this->assertAuthenticatedAs($customer->fresh(), 'web');
    }

    public function test_disabled_accounts_cannot_use_their_invitation(): void
    {
        $this->asManager();
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'invite']);
        $customer = User::query()->sole();
        $token = basename(parse_url($this->invitationUrl($customer), PHP_URL_PATH));
        $customer->forceFill(['is_active' => false])->save();

        $this->post(route('admin.customers.invite', $customer))->assertSessionHas('error');

        auth('admin')->logout();
        $this->post(route('account.setup.store'), ['token' => $token, 'email' => $customer->email, 'password' => 'MyOwn2027pw', 'password_confirmation' => 'MyOwn2027pw'])
            ->assertSessionHasErrors(['email' => 'This account has been disabled. Please contact us.']);
        $this->assertGuest('web');
    }

    public function test_the_list_filters_and_searches_the_new_fields(): void
    {
        $this->asManager();
        User::factory()->create(['name' => 'Active Annie', 'company' => 'Stage Pro']);
        User::factory()->disabled()->create(['name' => 'Blocked Bob']);

        $this->get('/admin/customers?status=disabled')->assertOk()->assertSee('Blocked Bob')->assertDontSee('Active Annie')->assertSee('已停用');
        $this->get('/admin/customers?q=Stage+Pro')->assertOk()->assertSee('Active Annie')->assertDontSee('Blocked Bob');
    }

    public function test_viewers_cannot_add_or_edit_customers(): void
    {
        $customer = User::factory()->create();
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::CustomersView])->create(), 'admin');

        $this->get('/admin/customers')->assertOk()->assertDontSee(route('admin.customers.create'));
        $this->get(route('admin.customers.show', $customer))->assertOk()->assertDontSee(route('admin.customers.edit', $customer));
        $this->get('/admin/customers/create')->assertForbidden();
        $this->post('/admin/customers', [...$this->profile(), 'password_mode' => 'invite'])->assertForbidden();
        $this->get(route('admin.customers.edit', $customer))->assertForbidden();
        $this->put(route('admin.customers.update', $customer), ['name' => 'X', 'email' => $customer->email])->assertForbidden();
        $this->post(route('admin.customers.invite', $customer))->assertForbidden();

        $this->assertSame(1, User::query()->count());
    }
}
