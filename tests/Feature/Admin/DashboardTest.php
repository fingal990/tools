<?php

namespace Tests\Feature\Admin;

use App\Services\OrderService;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private OrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->orders = app(OrderService::class);
    }

    public function test_revenue_counts_only_paid_orders_that_were_not_refunded(): void
    {
        $paid = $this->placeTestOrder();
        $this->orders->markPaid($paid, 'fake', 'a', $paid->total, 'USD');

        $refunded = $this->placeTestOrder();
        $this->orders->markPaid($refunded, 'fake', 'b', $refunded->total, 'USD');
        $this->orders->refund($refunded);

        $this->placeTestOrder();

        $report = app(SalesReport::class);
        $this->assertSame(4500, $report->revenue(now()->subDay(), now()));
        $this->assertSame(1, $report->orderCount(now()->subDay(), now()));

        $daily = $report->dailyRevenue(30);
        $this->assertCount(30, $daily);
        $this->assertSame(4500, $daily[now()->toDateString()]);
    }
}
