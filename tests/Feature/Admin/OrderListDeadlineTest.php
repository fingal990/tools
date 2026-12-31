<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * Orders list: the 「待付款（转账）」 tab and the 「付款截止」 column.
 */
class OrderListDeadlineTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    private function pending(string $gateway, mixed $expiresAt): Order
    {
        $order = $this->placeTestOrder(gateway: $gateway);
        $order->forceFill(['expires_at' => $expiresAt])->save();

        return $order;
    }

    /**
     * The 付款截止 cell of one order row.
     */
    private function deadlineCell(string $html, Order $order): string
    {
        $this->assertSame(1, preg_match('/<td[^>]*data-deadline="([a-z]+)"[^>]*data-order="'.$order->id.'"[^>]*>(.*?)<\/td>/s', $html, $m), "No deadline cell for #{$order->number}.");

        return $m[1].'|'.trim(preg_replace('/\s+/', ' ', strip_tags($m[2])));
    }

    public function test_the_transfer_tab_lists_pending_bank_transfer_orders_only(): void
    {
        $transfer = $this->pending('bank_transfer', now()->addDays(3));
        $card = $this->pending('fake', now()->addHour());
        $paidTransfer = $this->pending('bank_transfer', now()->addDays(3));
        app(OrderService::class)->confirmManualPayment($paidTransfer, 'HSBC-1', null, Admin::query()->first());

        $this->get('/admin/orders')
            ->assertOk()
            ->assertSeeInOrder(['待付款', '2', '待付款（转账）', '1', '待发货', '1']);

        $response = $this->get('/admin/orders?tab=transfer');
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*待付款（转账）/u', $response->getContent());
        $response->assertOk()
            ->assertSee('#'.$transfer->number)
            ->assertDontSee('#'.$card->number)
            ->assertDontSee('#'.$paidTransfer->number)
            ->assertSee('<th>付款截止</th>', false);
    }

    public function test_the_deadline_column_marks_soon_and_overdue_orders(): void
    {
        $later = $this->pending('bank_transfer', now()->addDays(3));
        $soon = $this->pending('bank_transfer', now()->addHours(5));
        $overdue = $this->pending('bank_transfer', now()->subHours(2));
        $paid = $this->pending('fake', now()->addHour());
        app(OrderService::class)->markPaid($paid, 'fake', 'ref-1', $paid->total, 'USD');

        $html = $this->get('/admin/orders')->assertOk()->assertSee('<th>付款截止</th>', false)->getContent();

        $this->assertSame('later|'.$later->expires_at->format('Y-m-d H:i'), $this->deadlineCell($html, $later));
        $this->assertStringStartsWith('soon|'.$soon->expires_at->format('Y-m-d H:i').' ', $this->deadlineCell($html, $soon));
        $this->assertStringContainsString('到期', $this->deadlineCell($html, $soon));
        $this->assertSame('overdue|'.$overdue->expires_at->format('Y-m-d H:i').' 已过期', $this->deadlineCell($html, $overdue));
        $this->assertSame('none|—', $this->deadlineCell($html, $paid));

        // Yellow within 24 hours, red when overdue.
        $this->assertMatchesRegularExpression('/data-deadline="soon"[^>]*class="[^"]*text-amber-700/', $html);
        $this->assertMatchesRegularExpression('/data-deadline="overdue"[^>]*class="[^"]*text-rose-600/', $html);
    }

    public function test_tabs_without_pending_orders_have_no_deadline_column(): void
    {
        $this->pending('bank_transfer', now()->addDays(3));

        $this->get('/admin/orders?tab=paid')->assertOk()->assertDontSee('<th>付款截止</th>', false)->assertDontSee('data-deadline=', false);
        $this->get('/admin/orders?tab=pending')->assertOk()->assertSee('<th>付款截止</th>', false);
    }
}
