<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Mail\AdminOrderCreated;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Quote;
use App\Models\QuoteNote;
use App\Models\User;
use App\Payments\PaymentSettings;
use App\Services\OrderService;
use App\Services\Quote\QuoteCalculator;
use App\Support\StoreSettings;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 后台开单：从报价单生成或手动新建订单，金额在服务器上重算，管库存的商品检查并扣库存；
 * 没收过钱之前可以修改，顾客在「我的订单」里看到它，只能银行转账。
 */
class AdminOrderFormTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private const PAYMENT_TERMS = '30% deposit by T/T, balance before shipment.';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('public');
        app(PaymentSettings::class)->save('bank_transfer', ['is_enabled' => true, 'options' => ['days' => 7]]);
        app(StoreSettings::class)->save(['quote_bank_info' => "Beneficiary: Bright LED Ltd\nSWIFT/BIC Code: CHASHKHH", 'quote_payment_term' => self::PAYMENT_TERMS]);
    }

    private function signIn(): Admin
    {
        $admin = Admin::factory()->create(['name' => 'Ada']);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * 顾客已经提交询盘的报价单：24 个按订单生产的箱体、一行收费的现货电源线（库存 100）、
     * 5 行「含在箱体价格里」的配件和 4 行可选项目。
     */
    private function quote(): Quote
    {
        $this->seed(DemoLedSeeder::class);
        app(StoreSettings::class)->save(['quote_payment_term' => self::PAYMENT_TERMS]);

        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $quote = Quote::fromScreenQuote(app(QuoteCalculator::class)->forSize($cabinet, 2, 3), null, '127.0.0.1', 'Test');
        $cable = Product::factory()->create(['name' => 'Power cable 3m', 'sku' => 'PC-3M', 'price' => 500, 'quantity' => 100]);

        $items = $quote->items;
        array_splice($items, 1, 0, [[
            'type' => 'component', 'name' => 'Power cable 3m', 'unit' => 'pcs', 'quantity' => 24, 'unit_price' => 500, 'amount' => 12000,
            'price_mode' => 'charged', 'note' => null, 'rule' => '1 per cabinet', 'product_id' => $cable->id,
        ]]);

        $quote->update([
            'items' => $items, 'total' => $quote->total + 12000, 'status' => QuoteStatus::Submitted, 'submitted_at' => now(),
            'name' => 'Ana Lopez', 'email' => 'ana@example.com', 'company' => 'Lopez Events', 'phone' => '+34 600 111 222', 'country' => 'ES',
        ]);

        return $quote->fresh();
    }

    /**
     * The form's starting state (customer, address, lines…) as the page hands it to the browser.
     *
     * @return array<string, mixed>
     */
    private function formState(string $html): array
    {
        $this->assertMatchesRegularExpression('#<script type="application/json" id="order-form-state">(.+?)</script>#s', $html);
        preg_match('#<script type="application/json" id="order-form-state">(.+?)</script>#s', $html, $m);

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * What the form posts.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $items, array $overrides = []): array
    {
        return [
            'customer' => ['email' => 'ana@example.com', 'name' => 'Ana Lopez', 'company' => 'Lopez Events', 'phone' => '+34 600 111 222'],
            'address' => [
                'first_name' => 'Ana', 'last_name' => 'Lopez', 'company' => 'Lopez Events', 'line1' => 'Calle Mayor 1', 'line2' => '',
                'city' => 'Madrid', 'state' => '', 'postal_code' => '28013', 'country_code' => 'ES', 'phone' => '+34 600 111 222',
            ],
            'items' => $items,
            'shipping_method_name' => 'Sea freight FOB',
            'shipping_total' => '0',
            'discount_total' => '0',
            'tax_total' => '0',
            'deposit_percent' => '30',
            'deposit_amount' => '',
            'payment_terms' => self::PAYMENT_TERMS,
            'notify_customer' => '0',
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(?Product $product, string $price, int $quantity, array $extra = []): array
    {
        return [
            'product_id' => $product?->id,
            'product_variant_id' => null,
            'name' => $product->name ?? 'Installation service',
            'sku' => $product->sku ?? '',
            'unit_price' => $price,
            'quantity' => $quantity,
            'note' => '',
            ...$extra,
        ];
    }

    public function test_the_create_page_carries_over_the_charged_and_included_lines_of_a_quote(): void
    {
        $quote = $this->quote();
        $this->signIn();

        $html = $this->get(route('admin.orders.create', ['quote' => $quote->id]))
            ->assertOk()
            ->assertSee('从报价单生成订单')
            ->assertSee($quote->number)
            ->assertSee('待付订金')
            ->assertSee('x-unsaved-guard', false)
            // 侧栏放的是状态和合计，没有要发布或排序的东西
            ->assertSee('>状态和金额</h2>', false)
            ->assertDontSee('发布与排序')
            ->getContent();
        $state = $this->formState($html);

        $this->assertSame(['email' => 'ana@example.com', 'name' => 'Ana Lopez', 'company' => 'Lopez Events', 'phone' => '+34 600 111 222'], $state['customer']);
        $this->assertSame(['Ana', 'Lopez', 'Lopez Events', 'ES'], [$state['address']['first_name'], $state['address']['last_name'], $state['address']['company'], $state['address']['country_code']]);
        $this->assertSame(self::PAYMENT_TERMS, $state['payment_terms']);
        $this->assertSame('30', $state['deposit_percent']);

        $lines = collect($state['items']);
        $this->assertSame(7, $lines->count(), 'cabinets, the charged cable and the 5 included lines');
        $this->assertSame(['ISR-P4.81-500x500', 24, '155.00'], [$lines[0]['sku'], $lines[0]['quantity'], $lines[0]['unit_price']]);
        $this->assertSame(['PC-3M', 24, '5.00'], [$lines[1]['sku'], $lines[1]['quantity'], $lines[1]['unit_price']]);
        $included = $lines->slice(2);
        $this->assertSame(['0.00'], $included->pluck('unit_price')->unique()->values()->all());
        $this->assertSame(['Included in display price'], $included->pluck('note')->unique()->values()->all());
        $this->assertContains('Screen required receiving card', $included->pluck('name')->all());

        // 可选项目列出来，默认不带进订单
        $this->assertSame(['Spare parts', 'Master controller sending card or video processor', 'Power distribution box', 'Installation structure'], array_column($state['optional'], 'name'));
        $this->assertNotContains('Spare parts', $lines->pluck('name')->all());
    }

    public function test_saving_an_order_from_a_quote_marks_the_quote_won_and_links_both_ways(): void
    {
        $quote = $this->quote();
        $admin = $this->signIn();
        $cable = Product::query()->where('sku', 'PC-3M')->sole();
        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $state = $this->formState($this->get(route('admin.orders.create', ['quote' => $quote->id]))->getContent());

        $response = $this->post(route('admin.orders.store'), $this->payload($state['items'], ['quote_id' => $quote->id]));

        $order = Order::query()->sole();
        $response->assertRedirect(route('admin.orders.show', $order))->assertSessionHas('success');

        $this->assertSame([Order::SOURCE_ADMIN, $quote->id, $admin->id, 'bank_transfer', OrderStatus::Pending, 'USD'], [$order->source, $order->quote_id, $order->created_by_admin_id, $order->payment_method, $order->status, $order->currency]);
        $this->assertNull($order->expires_at);
        $this->assertSame((string) (Order::NUMBER_OFFSET + $order->id), $order->number);
        $this->assertSame(40, strlen($order->token));
        $this->assertSame([$quote->total, $quote->total], [$order->subtotal, $order->total]);
        $this->assertSame((int) round($quote->total * 0.3), $order->deposit_amount);
        $this->assertSame(self::PAYMENT_TERMS, $order->payment_terms);
        $this->assertSame('Sea freight FOB', $order->shipping_method_name);
        $this->assertSame('Order created by staff from quotation '.$quote->number.'.', $order->history()->value('note'));
        $this->assertSame($admin->id, $order->history()->value('admin_id'));

        $items = $order->items;
        $this->assertCount(7, $items);
        $this->assertSame([$cabinet->id, 'ISR-P4.81-500x500', 15500, 24, 372000, false], [$items[0]->product_id, $items[0]->sku, $items[0]->unit_price, $items[0]->quantity, $items[0]->line_total, $items[0]->stock_reserved]);
        $this->assertSame([$cable->id, 'PC-3M', 500, 24, 12000, true], [$items[1]->product_id, $items[1]->sku, $items[1]->unit_price, $items[1]->quantity, $items[1]->line_total, $items[1]->stock_reserved]);
        $this->assertSame([null, 0, 0, 'Included in display price', false], [$items[2]->product_id, $items[2]->unit_price, $items[2]->line_total, $items[2]->note, $items[2]->stock_reserved]);
        $this->assertSame(76, $cable->fresh()->quantity, 'stock-tracked lines are reserved');

        // 报价单变「已成交」，跟进记录写着生成了哪张订单
        $quote->refresh();
        $this->assertSame(QuoteStatus::Won, $quote->status);
        $this->assertSame("已生成订单 #{$order->number}", $quote->notes()->where('type', QuoteNote::TYPE_NOTE)->value('body'));

        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('待付订金')
            ->assertSee('后台开单')
            ->assertSee(route('admin.quotes.show', $quote), false)
            ->assertSee($quote->number)
            ->assertSee('Included in display price')
            ->assertSee(self::PAYMENT_TERMS)
            ->assertSee(route('admin.orders.edit', $order), false);

        $this->get(route('admin.quotes.show', $quote))
            ->assertOk()
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertSee('#'.$order->number)
            ->assertSee('要重新开单，先取消这张订单。')
            ->assertDontSee(route('admin.orders.create', ['quote' => $quote->id]), false);

        // 发货以后订单不能取消，就不提「先取消」
        $order->update(['status' => OrderStatus::Shipped]);
        $this->get(route('admin.quotes.show', $quote))->assertOk()->assertSee('一张报价单只生成一张订单。')->assertDontSee('先取消这张订单');
        $order->update(['status' => OrderStatus::Pending]);

        $this->get(route('admin.orders.index'))->assertOk()->assertSee('后台开单')->assertSee('待付订金');

        // 一张报价单只生成一张订单：再点「生成订单」直接打开已有的订单，再提交也不会多一张
        $this->get(route('admin.orders.create', ['quote' => $quote->id]))->assertRedirect(route('admin.orders.show', $order));
        $this->post(route('admin.orders.store'), $this->payload($state['items'], ['quote_id' => $quote->id]))->assertSessionHasErrors('quote_id');
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(76, $cable->fresh()->quantity);
    }

    public function test_a_canceled_order_lets_the_quote_make_a_new_one(): void
    {
        $quote = $this->quote();
        $admin = $this->signIn();
        $state = $this->formState($this->get(route('admin.orders.create', ['quote' => $quote->id]))->getContent());
        $this->post(route('admin.orders.store'), $this->payload($state['items'], ['quote_id' => $quote->id]));
        app(OrderService::class)->cancel(Order::query()->sole(), null, $admin);

        $this->get(route('admin.orders.show', Order::query()->sole()))->assertOk();
        $this->get(route('admin.quotes.show', $quote))->assertSee(route('admin.orders.create', ['quote' => $quote->id]), false)->assertSee('已取消');
        $this->get(route('admin.orders.create', ['quote' => $quote->id]))->assertOk();
        $this->post(route('admin.orders.store'), $this->payload($state['items'], ['quote_id' => $quote->id]))->assertSessionHasNoErrors();
        $this->assertSame(2, Order::query()->where('quote_id', $quote->id)->count());
    }

    public function test_totals_are_recomputed_on_the_server_from_the_edited_prices(): void
    {
        $this->signIn();
        $cabinet = Product::factory()->madeToOrder()->create(['name' => 'P3.91 Cabinet', 'sku' => 'P391', 'price' => 15500]);

        // 单价降 5%（155.00 → 147.25），加一行自定义的安装费、海运费、折扣和税；浏览器传来的总额不算数
        $this->post(route('admin.orders.store'), $this->payload([
            $this->line($cabinet, '147.25', 24),
            $this->line(null, '350', 1, ['note' => 'On-site installation, 2 days']),
        ], [
            'shipping_total' => '800.00',
            'discount_total' => '20.5',
            'tax_total' => '15',
            'deposit_amount' => '1000.00',
            'subtotal' => '1', 'total' => '1',
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $subtotal = 24 * 14725 + 35000;
        $this->assertSame([$subtotal, 2050, 80000, 1500], [$order->subtotal, $order->discount_total, $order->shipping_total, $order->tax_total]);
        $this->assertSame($subtotal - 2050 + 80000 + 1500, $order->total);
        $this->assertSame(100000, $order->deposit_amount, 'the deposit typed in the form');
        $this->assertSame(['P391', 14725, 353400], [$order->items[0]->sku, $order->items[0]->unit_price, $order->items[0]->line_total]);
        $this->assertSame(['Installation service', null, null, 'On-site installation, 2 days'], [$order->items[1]->name, $order->items[1]->product_id, $order->items[1]->sku, $order->items[1]->note]);

        // 没填订金金额时按比例算；订金 0 表示不收订金
        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 3)], ['deposit_percent' => '50']))->assertSessionHasNoErrors();
        $this->assertSame(15000, Order::query()->latest('id')->first()->deposit_amount);
        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 3)], ['deposit_percent' => '0']))->assertSessionHasNoErrors();
        $noDeposit = Order::query()->latest('id')->first();
        $this->assertNull($noDeposit->deposit_amount);
        $this->get(route('admin.orders.show', $noDeposit))->assertSee('待付款')->assertDontSee('待付订金');
    }

    public function test_invalid_orders_are_refused_with_chinese_messages(): void
    {
        $this->signIn();
        $cabinet = Product::factory()->madeToOrder()->create(['price' => 10000]);
        $sized = Product::factory()->create(['price' => 1000, 'quantity' => 5]);
        ProductVariant::factory()->create(['product_id' => $sized->id, 'quantity' => 5]);

        $this->post(route('admin.orders.store'), $this->payload([]))->assertSessionHasErrors(['items' => '请至少添加一行商品。']);
        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 1)], ['customer' => ['email' => '', 'name' => 'Ana']]))->assertSessionHasErrors('customer.email');
        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '0', 1)]))->assertSessionHasErrors(['items' => '订单总额要大于 0。']);
        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 1)], ['deposit_amount' => '150']))->assertSessionHasErrors(['deposit_amount' => '订金不能超过订单总额 US$100.00。']);
        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 1)], ['discount_total' => '101']))->assertSessionHasErrors('discount_total');
        $this->post(route('admin.orders.store'), $this->payload([$this->line($sized, '10', 1)]))->assertSessionHasErrors(['items.0.product_variant_id' => '这个商品有规格，请重新搜索并选择具体规格。']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_stock_is_checked_and_reserved_and_returned_when_the_order_is_canceled(): void
    {
        $admin = $this->signIn();
        $tracked = Product::factory()->create(['name' => 'Receiving card', 'price' => 1000, 'quantity' => 5]);
        $sized = Product::factory()->create(['name' => 'Module', 'price' => 1000, 'quantity' => 0]);
        $variant = ProductVariant::factory()->create(['product_id' => $sized->id, 'name' => 'Indoor', 'sku' => 'MOD-IN', 'price' => 1500, 'quantity' => 2]);
        $made = Product::factory()->madeToOrder()->create(['price' => 90000]);

        $this->post(route('admin.orders.store'), $this->payload([$this->line($tracked, '10', 6)]))
            ->assertSessionHasErrors(['items.0.quantity' => 'Receiving card 库存不足：只剩 5 件。']);
        // 同一个商品分在两行，合起来也不能超过库存
        $this->post(route('admin.orders.store'), $this->payload([$this->line($tracked, '10', 3), $this->line($tracked, '10', 3)]))
            ->assertSessionHasErrors('items.1.quantity');
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(5, $tracked->fresh()->quantity);

        $this->post(route('admin.orders.store'), $this->payload([
            $this->line($tracked, '10', 3),
            $this->line($sized, '15', 2, ['product_variant_id' => $variant->id, 'sku' => '']),
            $this->line($made, '900', 4),
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame([2, 0, 0], [$tracked->fresh()->quantity, $variant->fresh()->quantity, $made->fresh()->quantity]);
        $this->assertSame([true, true, false], $order->items->pluck('stock_reserved')->all());
        $this->assertSame(['Indoor', 'MOD-IN'], [$order->items[1]->variant_name, $order->items[1]->sku]);

        app(OrderService::class)->cancel($order, null, $admin);

        $this->assertSame([5, 2, 0], [$tracked->fresh()->quantity, $variant->fresh()->quantity, $made->fresh()->quantity]);
    }

    public function test_an_order_can_be_edited_until_money_arrives(): void
    {
        $admin = $this->signIn();
        $tracked = Product::factory()->create(['name' => 'Receiving card', 'price' => 1000, 'quantity' => 5]);
        $other = Product::factory()->create(['name' => 'Hub board', 'price' => 2000, 'quantity' => 4]);
        $this->post(route('admin.orders.store'), $this->payload([$this->line($tracked, '10', 3), $this->line($other, '20', 2)]));
        $order = Order::query()->sole();
        $this->assertSame([2, 2], [$tracked->fresh()->quantity, $other->fresh()->quantity]);

        $state = $this->formState($this->get(route('admin.orders.edit', $order))->assertOk()->assertSee('编辑订单 #'.$order->number)->getContent());
        $this->assertSame(['Receiving card', 'Hub board'], array_column($state['items'], 'name'));
        $this->assertSame('ana@example.com', $state['customer']['email']);

        // 改数量、去掉一行：旧的库存先退回，再按新的明细扣；金额重算
        $this->put(route('admin.orders.update', $order), $this->payload([$this->line($tracked, '9.50', 5)], ['shipping_total' => '12']))
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame([0, 4], [$tracked->fresh()->quantity, $other->fresh()->quantity]);
        $this->assertCount(1, $order->items);
        $this->assertSame([4750, 1200, 5950, 1785], [$order->subtotal, $order->shipping_total, $order->total, $order->deposit_amount]);
        $this->assertSame('Order updated by staff.', $order->history->last()->note);

        // 超出库存时什么都不改
        $this->put(route('admin.orders.update', $order), $this->payload([$this->line($tracked, '9.50', 6)]))->assertSessionHasErrors('items.0.quantity');
        $this->assertSame([0, 5950], [$tracked->fresh()->quantity, $order->fresh()->total]);

        // 收到订金以后只能查看
        app(OrderService::class)->recordManualPayment($order->fresh(), 1785, now(), null, null, $admin);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertDontSee(route('admin.orders.edit', $order), false);
        $this->get(route('admin.orders.edit', $order))->assertRedirect(route('admin.orders.show', $order))->assertSessionHas('error');
        $this->put(route('admin.orders.update', $order), $this->payload([$this->line($tracked, '1', 1)]))->assertForbidden();
        $this->assertSame(5950, $order->fresh()->total);

        // 网站结账的订单不能在后台修改
        $checkout = $this->placeTestOrder();
        $this->get(route('admin.orders.show', $checkout))->assertOk()->assertSee('网站下单')->assertDontSee(route('admin.orders.edit', $checkout), false);
        $this->put(route('admin.orders.update', $checkout), $this->payload([$this->line($tracked, '1', 1)]))->assertForbidden();
    }

    public function test_the_order_is_linked_to_an_existing_customer_or_a_new_account(): void
    {
        $this->signIn();
        $cabinet = Product::factory()->madeToOrder()->create(['price' => 10000]);
        $existing = User::factory()->create(['email' => 'Ana@Example.com', 'name' => 'Ana L.']);

        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 1)]))->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame($existing->id, $order->user_id);
        $this->assertSame('Ana@Example.com', $order->email);
        $this->assertSame('Ana L.', $existing->fresh()->name, 'an existing customer keeps their details');
        $this->assertSame(1, User::query()->count());

        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '100', 1)], [
            'customer' => ['email' => 'nina@example.com', 'name' => 'Nina Novak', 'company' => 'Novak AV', 'phone' => '+386 1 234 567'],
        ]))->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message) => str_contains($message, '新建了客户账号'));
        $nina = User::query()->where('email', 'nina@example.com')->sole();
        $this->assertSame(['Nina Novak', 'Novak AV', '+386 1 234 567', 'ES', true], [$nina->name, $nina->company, $nina->phone, $nina->country_code, $nina->isActive()]);
        $this->assertSame($nina->id, Order::query()->latest('id')->first()->user_id);
    }

    public function test_the_customer_sees_the_order_with_bank_details_and_the_deposit_due_but_no_online_payment(): void
    {
        config(['payments.fake' => true]);
        $this->signIn();
        $customer = User::factory()->create(['email' => 'ana@example.com']);
        $cabinet = Product::factory()->madeToOrder()->create(['name' => 'P3.91 Cabinet', 'price' => 10000]);
        $this->post(route('admin.orders.store'), $this->payload([
            $this->line($cabinet, '1000', 2),
            $this->line(null, '0', 4, ['name' => 'Receiving card', 'note' => 'Included in display price']),
        ]));
        $order = Order::query()->sole();

        app()->setLocale('en');
        $this->actingAs($customer, 'web')->get('/account/orders')->assertOk()->assertSee('#'.$order->number)->assertSee('Awaiting deposit');

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Please pay by bank transfer')
            ->assertSeeInOrder(['Deposit due', '$600.00'])
            ->assertSee('CHASHKHH')
            ->assertSee(self::PAYMENT_TERMS)
            ->assertSee('Included in display price')
            ->assertDontSee(route('orders.pay', $order), false)
            ->assertDontSee('Prefer to pay online?');

        $this->post(route('orders.pay', $order), ['payment_method' => 'fake'])->assertSessionHasErrors('payment');
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_the_order_email_is_sent_only_when_ticked(): void
    {
        $this->signIn();
        $cabinet = Product::factory()->madeToOrder()->create(['name' => 'P3.91 Cabinet', 'price' => 10000]);

        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '1000', 2)]));
        Mail::assertNotQueued(AdminOrderCreated::class);

        $this->post(route('admin.orders.store'), $this->payload([$this->line($cabinet, '1000', 2)], ['notify_customer' => '1']))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '订单邮件'));
        $order = Order::query()->latest('id')->first();

        Mail::assertQueued(AdminOrderCreated::class, function (AdminOrderCreated $mail) use ($order): bool {
            $html = $mail->render();

            return $mail->hasTo('ana@example.com')
                && $mail->envelope()->subject === "Your order #{$order->number} is ready for payment"
                && str_contains($html, 'Deposit due')
                && str_contains($html, '$600.00')
                && str_contains($html, 'CHASHKHH')
                && str_contains($html, self::PAYMENT_TERMS)
                && str_contains($html, 'P3.91 Cabinet')
                && ! str_contains($html, '待付');
        });
    }

    public function test_the_product_and_customer_search_fill_the_form(): void
    {
        $this->signIn();
        $card = Product::factory()->create(['name' => 'Receiving card R708', 'name_zh' => '接收卡', 'sku' => 'LED-RC-R708', 'price' => 4500, 'quantity' => 12]);
        $module = Product::factory()->create(['name' => 'Indoor module', 'sku' => 'MOD', 'price' => 2000]);
        ProductVariant::factory()->create(['product_id' => $module->id, 'name' => 'P2.5', 'sku' => 'MOD-P25', 'price' => 2500, 'quantity' => 3]);
        Product::factory()->madeToOrder()->create(['name' => 'Rental cabinet R708 frame', 'sku' => 'CAB-R708', 'price' => 30000]);

        $results = $this->getJson(route('admin.orders.lookup.products', ['q' => 'r708']))->assertOk()->json('results');
        $this->assertSame(['LED-RC-R708', 'CAB-R708'], array_column($results, 'sku'));
        $this->assertSame(['Receiving card R708', '45.00', true, 12], [$results[0]['name'], $results[0]['unit_price'], $results[0]['tracks_stock'], $results[0]['stock']]);
        $this->assertFalse($results[1]['tracks_stock']);

        $variant = $this->getJson(route('admin.orders.lookup.products', ['q' => 'MOD-P25']))->json('results');
        $this->assertCount(1, $variant);
        $this->assertSame(['Indoor module', 'P2.5', 'MOD-P25', '25.00', 3], [$variant[0]['name'], $variant[0]['variant_name'], $variant[0]['sku'], $variant[0]['unit_price'], $variant[0]['stock']]);

        $user = User::factory()->create(['name' => 'Nina Novak', 'email' => 'nina@example.com', 'company' => 'Novak AV']);
        $user->addresses()->create(['first_name' => 'Nina', 'last_name' => 'Novak', 'line1' => 'Dunajska 5', 'city' => 'Ljubljana', 'country_code' => 'SI', 'is_default' => true]);

        $customers = $this->getJson(route('admin.orders.lookup.customers', ['q' => 'novak']))->assertOk()->json('results');
        $this->assertSame(['nina@example.com', 'Nina Novak', 'Novak AV', 'Ljubljana', 'SI'], [$customers[0]['email'], $customers[0]['name'], $customers[0]['company'], $customers[0]['address']['city'], $customers[0]['address']['country_code']]);
    }
}
