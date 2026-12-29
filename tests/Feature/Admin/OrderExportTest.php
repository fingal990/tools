<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class OrderExportTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    /**
     * @return list<list<string>>
     */
    private function rows(string $csv): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        return array_map(fn (string $line) => str_getcsv($line, escape: ''), array_values(array_filter(explode("\n", substr($csv, 3)))));
    }

    public function test_orders_are_exported_with_the_list_filters(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Manager)->create(), 'admin');
        $product = Product::factory()->create(['name' => 'Canvas Tote', 'price' => 2000, 'quantity' => 10, 'weight' => 500]);
        $pending = $this->placeTestOrder(product: $product);
        $paid = $this->placeTestOrder(product: $product, quantity: 1);
        app(OrderService::class)->markPaid($paid, 'fake', 'r-1', $paid->total, 'USD');

        $this->get('/admin/orders')->assertSee(route('admin.orders.export'), false)->assertSee('导出 CSV');

        $response = $this->get('/admin/orders/export')->assertOk()->assertDownload('orders-'.now()->format('Y-m-d').'.csv');
        $rows = $this->rows($response->streamedContent());

        $this->assertSame('订单号', $rows[0][0]);
        $this->assertCount(3, $rows);
        $byNumber = collect(array_slice($rows, 1))->keyBy(0);
        $this->assertSame('已付款', $byNumber[$paid->number][3]);
        $this->assertSame('Jane Doe', $byNumber[$paid->number][5]);
        $this->assertSame('United States', $byNumber[$paid->number][6]);
        $this->assertSame('Canvas Tote × 1', $byNumber[$paid->number][12]);
        $this->assertSame('20.00', $byNumber[$paid->number][13]);
        $this->assertSame(number_format($paid->total / 100, 2, '.', ''), $byNumber[$paid->number][18]);
        $this->assertSame('Test payment', $byNumber[$paid->number][20]);

        // 和列表一样的筛选
        $rows = $this->rows($this->get('/admin/orders/export?tab=paid')->streamedContent());
        $this->assertCount(2, $rows);
        $this->assertSame((string) $paid->number, $rows[1][0]);

        $rows = $this->rows($this->get('/admin/orders/export?status[]=pending')->streamedContent());
        $this->assertSame((string) $pending->number, $rows[1][0]);
    }

    public function test_formulas_in_customer_input_are_escaped(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
        $order = $this->placeTestOrder();
        $order->update(['email' => '=HYPERLINK("http://evil")@example.com']);

        $csv = $this->get('/admin/orders/export')->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_exporting_needs_its_own_permission(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin/orders')->assertOk()->assertDontSee('导出 CSV');
        $this->get('/admin/orders/export')->assertForbidden();

        $this->actingAs(Admin::factory()->withPermissions(['orders.export'])->create(), 'admin');
        $this->get('/admin/orders/export')->assertOk();
    }
}
