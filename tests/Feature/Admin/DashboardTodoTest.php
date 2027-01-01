<?php

namespace Tests\Feature\Admin;

use App\Enums\InquiryStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Quote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 仪表盘「今日待办」：待回复询盘、待回复报价、待收款订单、生产中待收尾款，「我的 / 全部」两份列表，
 * 以及「近 30 天首次回复中位数」。
 */
class DashboardTodoTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    /**
     * 权限测试用来检查仪表盘有没有露出看不到的模块的文字。
     */
    private const FORBIDDEN = ['商品管理', '订单管理', '询盘管理', '店铺设置', '管理员账号', '营业额', '访问统计', '待发货订单 <span', '低库存商品'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-02-10 12:00:00'));
    }

    private function as(array $permissions, array $attributes = []): Admin
    {
        $admin = Admin::factory()->withPermissions($permissions)->create($attributes);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function salesperson(string $name = 'Ada'): Admin
    {
        return Admin::factory()->role(RolePreset::Manager)->create(['name' => $name, 'receives_leads' => true]);
    }

    private function inquiry(string $name, int $minutesAgo, ?Admin $assignee = null, array $attributes = []): ContactMessage
    {
        return ContactMessage::factory()->create([
            'name' => $name,
            'company' => $name.' Ltd',
            'assigned_admin_id' => $assignee?->id,
            'created_at' => now()->subMinutes($minutesAgo),
            ...$attributes,
        ]);
    }

    private function quote(string $name, ?int $submittedMinutesAgo, ?Admin $assignee = null, array $attributes = []): Quote
    {
        static $n = 0;
        $n++;
        $quote = Quote::query()->create([
            'token' => Str::random(40), 'number' => sprintf('Q-20270210-%04d', $n),
            'status' => $submittedMinutesAgo === null ? QuoteStatus::Generated : QuoteStatus::Submitted,
            'summary' => ['product_name' => 'P4.81 Rental Cabinet'], 'items' => [], 'total' => 372000, 'currency' => 'USD',
            'name' => $name, 'email' => Str::lower($name).'@example.com', 'assigned_admin_id' => $assignee?->id,
            'submitted_at' => $submittedMinutesAgo === null ? null : now()->subMinutes($submittedMinutesAgo),
        ]);
        $quote->forceFill(['created_at' => now()->subDays(3), ...$attributes])->save();

        return $quote;
    }

    /**
     * 网站结账的银行转账订单（总额 $45.00），付款截止在 $minutesLeft 分钟后（负数 = 已过期）。
     */
    private function transferOrder(int $minutesLeft): Order
    {
        $order = $this->placeTestOrder(gateway: 'bank_transfer');
        $order->update(['expires_at' => now()->addMinutes($minutesLeft)]);

        return $order;
    }

    /**
     * 后台开的订单（总额 $45.00），$deposit 为订金（分）。
     */
    private function staffOrder(Admin $by, ?int $deposit = 1500, array $attributes = []): Order
    {
        $order = $this->placeTestOrder(gateway: 'bank_transfer');
        $order->update(['source' => Order::SOURCE_ADMIN, 'created_by_admin_id' => $by->id, 'deposit_amount' => $deposit, 'expires_at' => null, ...$attributes]);

        return $order;
    }

    private function inProduction(Admin $by, int $depositPaidDaysAgo): Order
    {
        return $this->staffOrder($by, 1500, [
            'status' => OrderStatus::InProduction, 'amount_paid' => 1500, 'deposit_paid_at' => now()->subDays($depositPaidDaysAgo),
        ]);
    }

    private function card(TestResponse $response): string
    {
        preg_match('/<section id="today-todo".*?<\/section>/s', (string) $response->getContent(), $match);

        return $match[0] ?? '';
    }

    /**
     * 一栏里按显示顺序的记录 id。
     *
     * @return list<int>
     */
    private function items(string $html, string $column, string $scope): array
    {
        preg_match_all('/data-todo-item="'.$column.':'.$scope.':(\d+)"/', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    /**
     * @return array<int, string> 记录 id => danger / warning / 空
     */
    private function tones(string $html, string $column, string $scope): array
    {
        preg_match_all('/data-todo-item="'.$column.':'.$scope.':(\d+)" data-tone="(\w*)"/', $html, $matches);

        return array_map('strval', array_combine(array_map('intval', $matches[1]), $matches[2]));
    }

    private function text(string $html, string $attribute, string $value): string
    {
        preg_match('/'.$attribute.'="'.preg_quote($value, '/').'"[^>]*>(.*?)</s', $html, $match);

        return trim($match[1] ?? '');
    }

    private function seedEveryColumn(Admin $owner): void
    {
        $this->inquiry('Olivia', 60, $owner);
        $this->quote('Quinn', 60, $owner);
        $this->transferOrder(600);
        $this->inProduction($owner, 2);
    }

    public function test_each_column_follows_the_view_permission_of_its_records(): void
    {
        $this->seedEveryColumn($this->salesperson());

        $this->as(['contact_messages.view']);
        $html = $this->card($this->get('/admin')->assertOk());
        $this->assertStringContainsString('待回复询盘', $html);
        $this->assertStringContainsString('data-median="inquiry:all"', $html);
        $this->assertStringContainsString('等着回复的客户，等得最久的排在最前面。「我的」只看分配给你的询盘。', $html);
        foreach (['报价', '订单', '待收', 'data-median="quote:all"'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }

        $this->as(['quotes.view']);
        $html = $this->card($this->get('/admin')->assertOk());
        $this->assertStringContainsString('待回复报价', $html);
        $this->assertStringContainsString('data-median="quote:all"', $html);
        foreach (['待回复询盘', '待收款订单', '生产中待收尾款', 'data-median="inquiry:all"'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }

        $this->as(['orders.view']);
        $html = $this->card($this->get('/admin')->assertOk());
        $this->assertStringContainsString('待收款订单', $html);
        $this->assertStringContainsString('生产中待收尾款', $html);
        $this->assertStringContainsString('还没收齐的订单款项，付款截止近的排在最前面。', $html);
        foreach (['待回复询盘', '待回复报价', '首次回复中位数', '询盘', '报价', '「我的」'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $html);
        }

        $this->as(['products.view', 'reports.view', 'statistics.view']);
        $this->get('/admin')->assertOk()->assertDontSee('今日待办')->assertDontSee('today-todo', false);
    }

    public function test_inquiries_without_a_first_reply_are_listed_longest_waiting_first_and_turn_red_after_24_hours(): void
    {
        $me = $this->salesperson('Ada');
        $other = $this->salesperson('Ben');
        $late = $this->inquiry('Late', 30 * 60, $me);
        $recent = $this->inquiry('Recent', 5 * 60, $me);
        $almost = $this->inquiry('Almost', 24 * 60 - 1, $other);
        $overdue = $this->inquiry('Overdue', 24 * 60 + 1, null);
        // 回复过的、已经开始跟进的、无效的都不算待回复
        $this->inquiry('Replied', 50 * 60, $me, ['first_responded_at' => now()->subHours(40)]);
        $this->inquiry('Following', 50 * 60, $me, ['status' => InquiryStatus::Following]);
        $this->inquiry('Spam', 50 * 60, null, ['status' => InquiryStatus::Invalid]);

        $this->actingAs($me, 'admin');
        $html = $this->card($this->get('/admin')->assertOk());

        $this->assertSame([$late->id, $recent->id], $this->items($html, 'inquiry', 'mine'));
        $this->assertSame([$late->id, $overdue->id, $almost->id, $recent->id], $this->items($html, 'inquiry', 'all'));
        $this->assertSame('2', $this->text($html, 'data-todo-count', 'inquiry:mine'));
        $this->assertSame('4', $this->text($html, 'data-todo-count', 'inquiry:all'));
        $this->assertSame([$late->id => 'danger', $overdue->id => 'danger', $almost->id => '', $recent->id => ''], $this->tones($html, 'inquiry', 'all'));
        $this->assertStringContainsString('等了 30 小时', $html);
        $this->assertStringContainsString('等了 5 小时', $html);
        $this->assertStringContainsString(e(route('admin.contact-messages.show', $late)), $html);
        // 「全部」里写出负责人，没有负责人的写「未分配」
        $this->assertStringContainsString('Ben', $html);
        $this->assertStringContainsString('未分配', $html);
        $this->assertStringContainsString(e(route('admin.contact-messages.index', ['assignee' => 'mine', 'status' => 'new', 'sort' => 'created', 'dir' => 'asc'])), $html);
        $this->assertStringContainsString(e(route('admin.contact-messages.index', ['assignee' => 'all', 'status' => 'new', 'sort' => 'created', 'dir' => 'asc'])), $html);
    }

    public function test_each_column_shows_the_five_longest_waiting(): void
    {
        $me = $this->salesperson();
        $ids = collect(range(1, 7))->map(fn (int $i) => $this->inquiry('Lead '.$i, 100 - $i, $me)->id);

        $this->actingAs($me, 'admin');
        $html = $this->card($this->get('/admin'));

        $this->assertSame($ids->take(5)->all(), $this->items($html, 'inquiry', 'mine'));
        $this->assertSame('7', $this->text($html, 'data-todo-count', 'inquiry:mine'));
    }

    public function test_quotes_wait_from_the_moment_the_customer_submitted_them(): void
    {
        $me = $this->salesperson('Ada');
        $fresh = $this->quote('Fresh', 2 * 60, $me);
        $stale = $this->quote('Stale', 26 * 60, $me);
        $unassigned = $this->quote('Nobody', 60, null);
        // 只生成、没提交询盘的报价单不是线索；回复过的和已联系的不算待回复
        $this->quote('Generated', null, null);
        $this->quote('Replied', 40 * 60, $me, ['first_responded_at' => now()->subHours(30)]);
        $this->quote('Contacted', 40 * 60, $me, ['status' => QuoteStatus::Contacted]);

        $this->actingAs($me, 'admin');
        $html = $this->card($this->get('/admin')->assertOk());

        $this->assertSame([$stale->id, $fresh->id], $this->items($html, 'quote', 'mine'));
        $this->assertSame([$stale->id, $fresh->id, $unassigned->id], $this->items($html, 'quote', 'all'));
        $this->assertSame([$stale->id => 'danger', $fresh->id => ''], $this->tones($html, 'quote', 'mine'));
        // 报价单三天前就生成了，等待时间从提交询盘算起
        $this->assertStringContainsString('等了 2 小时', $html);
        $this->assertStringContainsString($fresh->number, $html);
        $this->assertSame('3', $this->text($html, 'data-todo-count', 'quote:all'));
        $this->assertStringContainsString(e(route('admin.quotes.index', ['assignee' => 'mine', 'status' => 'submitted', 'sort' => 'submitted', 'dir' => 'asc'])), $html);
    }

    public function test_payments_due_put_transfer_deadlines_first_then_staff_orders_with_what_is_still_due(): void
    {
        $me = $this->salesperson('Ada');
        $other = $this->salesperson('Ben');
        $later = $this->transferOrder(3 * 24 * 60);
        $soon = $this->transferOrder(5 * 60);
        $expired = $this->transferOrder(-60);
        $mineWithDeposit = $this->staffOrder($me, 1500, ['amount_paid' => 500]);
        $othersInFull = $this->staffOrder($other, null);
        // 网上付款的待付款订单、已付款和生产中的订单不在这一栏
        $this->placeTestOrder();
        $this->staffOrder($me, null, ['status' => OrderStatus::Paid, 'amount_paid' => 4500, 'paid_at' => now()]);
        $this->inProduction($me, 1);

        $this->actingAs($me, 'admin');
        $html = $this->card($this->get('/admin')->assertOk());

        $this->assertSame([$expired->id, $soon->id, $later->id, $mineWithDeposit->id, $othersInFull->id], $this->items($html, 'payment', 'all'));
        $this->assertSame([$mineWithDeposit->id], $this->items($html, 'payment', 'mine'));
        $this->assertSame('5', $this->text($html, 'data-todo-count', 'payment:all'));
        $this->assertSame('1', $this->text($html, 'data-todo-count', 'payment:mine'));
        $this->assertSame([$expired->id => 'danger', $soon->id => 'warning', $later->id => '', $mineWithDeposit->id => '', $othersInFull->id => ''], $this->tones($html, 'payment', 'all'));
        $this->assertStringContainsString('已过期', $html);
        $this->assertStringContainsString('还剩 5 小时', $html);
        $this->assertStringContainsString('待收订金 US$10.00', $html);
        $this->assertStringContainsString('待收 US$45.00', $html);
        // 网站下单的转账订单不分负责人：「我的」里提示去「全部」看
        $this->assertStringContainsString('另有 3 张网站下单的转账订单', $html);
        $this->assertStringContainsString(e(route('admin.orders.index', ['tab' => 'transfer'])), $html);
    }

    public function test_orders_in_production_are_listed_by_when_the_deposit_arrived(): void
    {
        $me = $this->salesperson('Ada');
        $other = $this->salesperson('Ben');
        $old = $this->inProduction($other, 10);
        $new = $this->inProduction($me, 2);

        $this->actingAs($me, 'admin');
        $html = $this->card($this->get('/admin')->assertOk());

        $this->assertSame([$old->id, $new->id], $this->items($html, 'production', 'all'));
        $this->assertSame([$new->id], $this->items($html, 'production', 'mine'));
        $this->assertStringContainsString('待收尾款 US$30.00', $html);
        $this->assertStringContainsString('订金 '.now()->subDays(10)->format('m-d').' 到账', $html);
        $this->assertStringContainsString(e(route('admin.orders.index', ['tab' => 'production'])), $html);
    }

    public function test_empty_columns_say_so(): void
    {
        $this->as(['contact_messages.view', 'quotes.view', 'orders.view']);

        $this->get('/admin')->assertOk()
            ->assertSee('没有等待回复的询盘')
            ->assertSee('没有等待回复的报价')
            ->assertSee('没有待收款的订单')
            ->assertSee('没有待收尾款的订单');
    }

    public function test_salespeople_start_on_mine_and_everyone_else_on_all(): void
    {
        $me = $this->salesperson();
        $this->actingAs($me, 'admin');
        $this->get('/admin')->assertOk()
            ->assertSee("var scope = 'mine';", false)
            ->assertSee("'adm_todo_scope_{$me->id}'", false)
            ->assertSee('adminTodoScope', false)
            ->assertSee('「我的」只看分配给你的询盘和报价单、你在后台开的订单。');

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get('/admin')->assertOk()->assertSee("var scope = 'all';", false);

        // 没有能分给自己的线索、也不能开单的人没有「我的」
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');
        $html = $this->card($this->get('/admin')->assertOk());
        $this->assertStringContainsString('待收款订单', $html);
        $this->assertStringNotContainsString('adminTodoScope', $html);
        $this->assertStringNotContainsString(':mine', $html);
        $this->get('/admin')->assertDontSee('adm_todo_scope', false);
    }

    public function test_first_reply_medians_cover_replies_of_the_last_30_days(): void
    {
        $me = $this->salesperson('Ada');
        $other = $this->salesperson('Ben');
        $replied = fn (?Admin $assignee, int $waitedMinutes, int $repliedDaysAgo = 1) => $this->inquiry('R', $repliedDaysAgo * 24 * 60 + $waitedMinutes, $assignee, [
            'status' => InquiryStatus::Following, 'first_responded_at' => now()->subDays($repliedDaysAgo),
        ]);
        $replied($me, 60);
        $replied($me, 180);
        $replied($other, 120);
        $replied(null, 600);
        // 31 天前的回复和还没回复的不算
        $replied($me, 6000, 31);
        $this->inquiry('Waiting', 9000, $me);
        $this->quote('Q', 3 * 24 * 60, $other, ['status' => QuoteStatus::Contacted, 'first_responded_at' => now()->subDays(3)->addMinutes(45)]);

        $this->actingAs($me, 'admin');
        $html = $this->card($this->get('/admin')->assertOk());

        $this->assertSame('2 小时', $this->text($html, 'data-median', 'inquiry:mine'));
        $this->assertSame('2 小时 30 分钟', $this->text($html, 'data-median', 'inquiry:all'));
        $this->assertSame('—', $this->text($html, 'data-median', 'quote:mine'));
        $this->assertSame('45 分钟', $this->text($html, 'data-median', 'quote:all'));
        $this->assertStringContainsString('近 30 天回复了 4 条', $html);
        $this->assertStringContainsString('近 30 天还没有回复记录', $html);
    }

    public function test_the_card_never_names_a_restricted_module(): void
    {
        $owner = Admin::factory()->create();
        $this->seedEveryColumn($owner);
        $this->staffOrder($owner);

        $admins = [
            Admin::factory()->withPermissions(['contact_messages.view', 'quotes.view', 'orders.view'])->create(['receives_leads' => true]),
            Admin::factory()->role(RolePreset::Fulfillment)->create(),
            Admin::factory()->role(RolePreset::Manager)->create(['receives_leads' => true]),
            Admin::factory()->withPermissions(['contact_messages.view'])->create(),
        ];
        foreach ($admins as $admin) {
            $html = $this->card($this->actingAs($admin, 'admin')->get('/admin')->assertOk());
            $this->assertStringContainsString('今日待办', $html);
            foreach (self::FORBIDDEN as $text) {
                $this->assertStringNotContainsString($text, $html, "「{$text}」 on the card of {$admin->role?->name}");
            }
        }

        // 只能看询盘的人在整页上也看不到订单和报价的待办
        $this->get('/admin')->assertOk()->assertDontSee('待收款订单')->assertDontSee('待回复报价')->assertDontSee('订单管理');
    }

    public function test_the_dashboard_still_opens_for_every_role(): void
    {
        $owner = Admin::factory()->create();
        $this->seedEveryColumn($owner);
        $this->staffOrder($owner);

        $admins = [
            ...array_map(fn (RolePreset $preset) => Admin::factory()->role($preset)->create(), RolePreset::cases()),
            $this->salesperson(),
            Admin::factory()->withPermissions([])->create(),
        ];
        foreach ($admins as $admin) {
            $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('欢迎回来');
        }
    }
}
