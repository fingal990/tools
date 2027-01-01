<?php

namespace Tests\Feature\Admin;

use App\Enums\InquiryStatus;
use App\Enums\QuoteStatus;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Services\Quote\QuoteCalculator;
use App\Support\Money;
use App\Support\Sales\CustomerTimeline;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 一位客户的往来记录（询盘、报价单、订单）：客户详情页的「往来记录」卡片、游客的往来记录页、详情页的「全部记录」链接。
 */
class CustomerTimelineTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function owner(): Admin
    {
        $owner = Admin::factory()->create(['name' => 'Owner']);
        $this->actingAs($owner, 'admin');

        return $owner;
    }

    private function as(array $permissions): Admin
    {
        $admin = Admin::factory()->withPermissions($permissions)->create();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function quote(array $attributes = [], ?string $createdAt = null): Quote
    {
        static $n = 0;
        $n++;

        $quote = Quote::query()->create([
            'token' => Str::random(40), 'number' => sprintf('Q-20270201-%04d', $n), 'status' => QuoteStatus::Generated,
            'summary' => ['product_name' => 'P4.81 Rental Cabinet', 'actual_width' => 3000, 'actual_height' => 2000],
            'items' => [], 'total' => 372000, 'currency' => 'USD',
            ...$attributes,
        ]);

        if ($createdAt) {
            $quote->forceFill(['created_at' => $createdAt])->save();
        }

        return $quote;
    }

    /**
     * 报价器算出来的完整报价单（打开后台报价单详情页时要用到完整的快照）。
     */
    private function calculatedQuote(array $attributes = []): Quote
    {
        if (! Product::query()->where('sku', 'ISR-P4.81-500x500')->exists()) {
            Storage::fake('public');
            $this->seed(DemoLedSeeder::class);
        }

        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $quote = Quote::fromScreenQuote(app(QuoteCalculator::class)->forSize($cabinet, 2, 3), null, '127.0.0.1', 'Test');
        $quote->update($attributes);

        return $quote;
    }

    private function inquiry(array $attributes = [], ?string $createdAt = null): ContactMessage
    {
        $inquiry = ContactMessage::factory()->create($attributes);

        if ($createdAt) {
            $inquiry->forceFill(['created_at' => $createdAt])->save();
        }

        return $inquiry;
    }

    private function order(?User $user, string $email, ?string $createdAt = null): Order
    {
        $order = $this->placeTestOrder($user);
        $order->forceFill(['email' => $email, ...($createdAt ? ['created_at' => $createdAt] : [])])->save();

        return $order;
    }

    public function test_records_are_merged_by_account_or_email_ignoring_letter_case(): void
    {
        $owner = $this->owner();
        app()->setLocale('zh_CN');
        $sales = Admin::factory()->create(['name' => 'Ada']);
        $customer = User::factory()->create(['email' => 'Jane@Lantern.example']);

        $inquiry = $this->inquiry(['email' => 'jane@lantern.EXAMPLE', 'status' => InquiryStatus::Following, 'assigned_admin_id' => $sales->id], '2027-02-01 09:00:00');
        // 登录后生成、还没提交询盘的报价单只有 user_id，没有邮箱
        $ownQuote = $this->quote(['user_id' => $customer->id], '2027-02-02 09:00:00');
        $guestQuote = $this->quote(['email' => 'JANE@lantern.example', 'name' => 'Jane', 'status' => QuoteStatus::Submitted, 'submitted_at' => now()], '2027-02-03 09:00:00');
        $accountOrder = $this->order($customer, 'Jane@Lantern.example', '2027-02-04 09:00:00');
        $guestOrder = $this->order(null, 'jane@LANTERN.example', '2027-02-05 09:00:00');

        // 别人的记录不算
        $this->inquiry(['email' => 'other@example.com']);
        $this->quote(['email' => 'jane@lantern.example.org']);
        $this->order(User::factory()->create(), 'someone@example.com');

        $timeline = CustomerTimeline::for($customer, $customer->email, $owner);

        $this->assertSame(5, $timeline->count());
        $this->assertSame(1, $timeline->count('inquiry'));
        $this->assertSame(2, $timeline->count('quote'));
        $this->assertSame(2, $timeline->count('order'));

        $entries = $timeline->entries();
        $this->assertSame(
            ['#'.$guestOrder->number, '#'.$accountOrder->number, $guestQuote->number, $ownQuote->number, '联系页留言'],
            $entries->pluck('title')->all(),
        );

        $inquiryEntry = $entries->last();
        $this->assertSame('inquiry', $inquiryEntry->type);
        $this->assertSame('跟进中', $inquiryEntry->statusLabel);
        $this->assertSame('primary', $inquiryEntry->statusColor);
        $this->assertSame('Ada', $inquiryEntry->assignee);
        $this->assertNull($inquiryEntry->amount);
        $this->assertSame(route('admin.contact-messages.show', $inquiry), $inquiryEntry->url);

        $quoteEntry = $entries->firstWhere('title', $guestQuote->number);
        $this->assertSame('新询盘', $quoteEntry->statusLabel);
        $this->assertSame(Money::format(372000), $quoteEntry->amount);
        $this->assertSame(route('admin.quotes.show', $guestQuote), $quoteEntry->url);

        $orderEntry = $entries->first();
        $this->assertSame('待付款', $orderEntry->statusLabel);
        $this->assertSame(Money::format($guestOrder->total), $orderEntry->amount);
        $this->assertSame(route('admin.orders.show', $guestOrder), $orderEntry->url);

        // 游客：只按邮箱合并，大小写不同也算
        $guest = CustomerTimeline::for(null, 'JANE@LANTERN.EXAMPLE', $owner);
        $this->assertSame(['inquiry' => 1, 'quote' => 1, 'order' => 2], [
            'inquiry' => $guest->count('inquiry'), 'quote' => $guest->count('quote'), 'order' => $guest->count('order'),
        ]);
    }

    public function test_the_customer_page_shows_the_records_card_with_tabs(): void
    {
        $this->owner();
        $customer = User::factory()->create(['email' => 'jane@lantern.example']);
        $quote = $this->quote(['email' => 'Jane@Lantern.example', 'status' => QuoteStatus::Submitted, 'submitted_at' => now()]);
        $this->inquiry(['email' => 'jane@lantern.example']);
        $order = $this->order($customer, $customer->email);

        $html = $this->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSeeText('往来记录')
            ->assertSeeInOrder(['往来记录', '订单记录'])
            ->assertSee(route('admin.quotes.show', $quote), false)
            ->assertSee(route('admin.orders.show', $order), false)
            ->getContent();

        foreach (['全部' => 3, '询盘' => 1, '报价' => 1, '订单' => 1] as $label => $count) {
            $this->assertMatchesRegularExpression('/data-records-tab="[a-z]+"[^>]*>\s*'.$label.'\s*<span[^>]*>'.$count.'<\/span>/u', $html, $label);
        }

        // 没有 JS 时标签是普通链接：?records=quote 只显示报价单
        $html = $this->get(route('admin.customers.show', [$customer, 'records' => 'quote']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-records-tab="quote"[^>]*aria-current="true"/', $html);
        $this->assertMatchesRegularExpression('/data-record="order"[^>]*style="display: none"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-record="quote"[^>]*style="display: none"/', $html);
    }

    public function test_a_guest_lookup_shows_the_records_and_offers_to_create_an_account(): void
    {
        $this->owner();
        $this->inquiry(['email' => 'ana@example.com', 'name' => 'Ana Lopez', 'company' => 'Lopez Events', 'phone' => '+34 600 111 222', 'country' => 'ES'], '2027-02-01 09:00:00');
        $quote = $this->quote(['email' => 'ANA@example.com', 'name' => 'Ana López', 'status' => QuoteStatus::Submitted, 'submitted_at' => now()], '2027-02-02 09:00:00');
        $order = $this->order(null, 'Ana@Example.com', '2027-02-03 09:00:00');

        $response = $this->get(route('admin.customers.lookup', ['email' => 'Ana@Example.com']))->assertOk();
        $html = $response->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));
        $response->assertSeeText('Ana López')
            ->assertSee('ana@example.com')
            ->assertSeeText('还没有注册客户账号')
            ->assertSee(route('admin.quotes.show', $quote), false)
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertSeeText('联系页留言')
            ->assertSeeText('为他创建客户账号');

        // 按钮带上最近记录里的资料，预填添加客户页
        $create = route('admin.customers.create', ['email' => 'ana@example.com', 'name' => 'Ana López', 'company' => 'Lopez Events', 'phone' => '+34 600 111 222', 'country_code' => 'ES']);
        $response->assertSee('href="'.e($create).'"', false);

        $this->get($create)
            ->assertOk()
            ->assertSee('value="Ana López"', false)
            ->assertSee('value="ana@example.com"', false)
            ->assertSee('value="Lopez Events"', false)
            ->assertSee('value="+34 600 111 222"', false);
    }

    public function test_the_create_page_ignores_odd_prefill_values(): void
    {
        $this->owner();

        $this->get(route('admin.customers.create', ['name' => ['x'], 'email' => 'a@example.com', 'country_code' => 'XX']))
            ->assertOk()
            ->assertSee('value="a@example.com"', false)
            ->assertDontSee('value="XX"', false);
    }

    public function test_a_lookup_for_a_registered_email_opens_the_customer_page(): void
    {
        $this->owner();
        $customer = User::factory()->create(['email' => 'jane@lantern.example']);

        $this->get(route('admin.customers.lookup', ['email' => 'JANE@lantern.example']))
            ->assertRedirect(route('admin.customers.show', $customer));

        // 看不了客户资料的人留在往来记录页，也没有「创建账号」
        $this->as(['orders.view']);
        $order = $this->order($customer, $customer->email);

        $this->get(route('admin.customers.lookup', ['email' => 'jane@lantern.example']))
            ->assertOk()
            ->assertSeeText('已经注册了客户账号')
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertDontSeeText('为他创建客户账号');
    }

    public function test_the_lookup_page_checks_the_email_and_the_permissions(): void
    {
        $this->owner();

        $this->from(route('admin.orders.index'))
            ->get(route('admin.customers.lookup', ['email' => 'not-an-email']))
            ->assertRedirect(route('admin.orders.index'))
            ->assertSessionHas('error');
        $this->get(route('admin.customers.lookup'))->assertRedirect();

        $this->as(['products.view', 'customers.view']);
        $this->get(route('admin.customers.lookup', ['email' => 'ana@example.com']))->assertForbidden();

        // 只能看订单：能打开，但没有「创建账号」（要 customers.create）
        $this->as(['orders.view']);
        $this->get(route('admin.customers.lookup', ['email' => 'ana@example.com']))->assertOk()->assertDontSeeText('为他创建客户账号');
    }

    public function test_only_record_types_the_admin_may_view_are_shown(): void
    {
        $customer = User::factory()->create(['email' => 'jane@lantern.example']);
        $inquiry = $this->inquiry(['email' => 'jane@lantern.example']);
        $quote = $this->quote(['email' => 'jane@lantern.example', 'status' => QuoteStatus::Submitted, 'submitted_at' => now()]);
        $order = $this->order($customer, $customer->email);

        $this->as(['customers.view', 'quotes.view']);
        $html = $this->get(route('admin.customers.show', $customer))->assertOk()
            ->assertSeeText('往来记录')
            ->assertSee(route('admin.quotes.show', $quote), false)
            ->assertDontSee(route('admin.contact-messages.show', $inquiry), false)
            ->assertDontSee('data-records-tab="inquiry"', false)
            ->assertDontSee('data-records-tab="order"', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/data-records-tab="all"[^>]*>\s*全部\s*<span[^>]*>1<\/span>/u', $html);

        $this->as(['contact_messages.view']);
        $this->get(route('admin.customers.lookup', ['email' => 'jane@lantern.example']))->assertOk()
            ->assertSee(route('admin.contact-messages.show', $inquiry), false)
            ->assertDontSee(route('admin.quotes.show', $quote), false)
            ->assertDontSee(route('admin.orders.show', $order), false);

        // 只能看客户：没有能显示的类型，不显示卡片
        $this->as(['customers.view']);
        $this->get(route('admin.customers.show', $customer))->assertOk()->assertDontSeeText('往来记录');
    }

    public function test_show_pages_link_to_all_records_of_the_customer(): void
    {
        $this->owner();
        $inquiry = $this->inquiry(['email' => 'Ana@example.com']);
        $quote = $this->calculatedQuote(['email' => 'ana@example.com', 'name' => 'Ana', 'status' => QuoteStatus::Submitted, 'submitted_at' => now()]);
        $order = $this->order(null, 'ANA@example.com');
        // 往来记录页的网址统一用小写邮箱
        $lookup = route('admin.customers.lookup', ['email' => 'ana@example.com']);

        $this->get(route('admin.contact-messages.show', $inquiry))->assertOk()
            ->assertSee('href="'.e($lookup).'"', false)
            ->assertSeeText('这位客户的全部记录（3 条）');
        $this->get(route('admin.quotes.show', $quote))->assertOk()
            ->assertSee('href="'.e($lookup).'"', false)
            ->assertSeeText('这位客户的全部记录（3 条）');
        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSeeText('这位客户的全部记录（3 条）');

        // 有客户账号时链接到客户详情页
        $customer = User::factory()->create(['email' => 'ana@example.com']);
        $this->get(route('admin.contact-messages.show', $inquiry))
            ->assertSee('href="'.route('admin.customers.show', $customer).'"', false)
            ->assertSeeText('这位客户的全部记录（3 条）');

        // 没有邮箱（只生成、没提交询盘）时不显示
        $this->get(route('admin.quotes.show', $this->calculatedQuote()))->assertOk()->assertDontSeeText('这位客户的全部记录');

        // 条数只算当前管理员能看的
        $this->as(['contact_messages.view']);
        $this->get(route('admin.contact-messages.show', $inquiry))->assertOk()
            ->assertSee('href="'.e($lookup).'"', false)
            ->assertSeeText('这位客户的全部记录（1 条）');
    }

    public function test_each_type_shows_at_most_the_latest_fifty(): void
    {
        $owner = $this->owner();
        ContactMessage::factory()->count(CustomerTimeline::LIMIT + 1)->create(['email' => 'busy@example.com']);

        $timeline = CustomerTimeline::for(null, 'busy@example.com', $owner);
        $this->assertSame(CustomerTimeline::LIMIT + 1, $timeline->count('inquiry'));
        $this->assertCount(CustomerTimeline::LIMIT, $timeline->entries('inquiry'));
        $this->assertTrue($timeline->isCut('inquiry'));

        $this->get(route('admin.customers.lookup', ['email' => 'busy@example.com']))->assertOk()
            ->assertSeeText('询盘只显示最近 50 条（共 51 条）')
            ->assertSee(e(route('admin.contact-messages.index', ['q' => 'busy@example.com', 'assignee' => 'all'])), false);
    }
}
