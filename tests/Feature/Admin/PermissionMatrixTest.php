<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\MediaFile;
use App\Models\Order;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Quote;
use App\Models\ReplyTemplate;
use App\Models\ShippingZone;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Media\MediaLibrary;
use App\Services\OrderService;
use App\Services\Quote\QuoteCalculator;
use Database\Seeders\DemoLedSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

/**
 * 自定义角色：每个按钮和接口都按具体的「模块.动作」检查。
 */
class PermissionMatrixTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    private function as(array $permissions): Admin
    {
        $admin = Admin::factory()->withPermissions($permissions)->create();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_view_only_product_access_hides_every_write_action(): void
    {
        $product = Product::factory()->create(['name' => 'Rain Jacket', 'price' => 2500]);
        $this->as(['products.view']);

        $this->get('/admin/products')
            ->assertOk()
            ->assertSee('Rain Jacket')
            ->assertDontSee('添加新商品')
            ->assertDontSee('导入 / 导出')
            ->assertDontSee(route('admin.products.bulk-destroy'), false)
            ->assertDontSee('adminToggle', false)
            ->assertDontSee('action="'.route('admin.products.destroy', $product).'"', false)
            ->assertSee('title="查看"', false);

        $this->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('只读：')
            ->assertSee('<fieldset disabled', false)
            ->assertDontSee('保存修改')
            ->assertDontSee('删除商品');

        $this->put("/admin/products/{$product->id}", ['name' => 'Hacked', 'price' => '1'])->assertForbidden();
        $this->patchJson("/admin/products/{$product->id}/toggle", ['field' => 'is_active', 'value' => false])->assertForbidden();
        $this->post('/admin/products/bulk-destroy', ['ids' => [$product->id]])->assertForbidden();
        $this->delete("/admin/products/{$product->id}")->assertForbidden();
        $this->get('/admin/products/create')->assertForbidden();
        $this->post('/admin/products', ['name' => 'New', 'price' => '1'])->assertForbidden();
        $this->get('/admin/products/export/products')->assertForbidden();
        $this->assertSame('Rain Jacket', $product->fresh()->name);
    }

    public function test_update_without_delete_keeps_editing_but_hides_deleting(): void
    {
        $product = Product::factory()->create();
        $this->as(['products.update']);

        $this->get('/admin/products')->assertSee('adminToggle', false)->assertSee('title="编辑"', false)->assertDontSee('批量删除');
        $this->get("/admin/products/{$product->id}/edit")->assertDontSee('只读：')->assertSee('保存修改')->assertDontSee('删除商品');
        $this->patchJson("/admin/products/{$product->id}/toggle", ['field' => 'is_active', 'value' => false])->assertOk();
        $this->delete("/admin/products/{$product->id}")->assertForbidden();
    }

    public function test_csv_import_and_export_are_separate(): void
    {
        $this->as(['products.export']);
        $this->get('/admin/products')->assertSee('导出商品（CSV）')->assertDontSee('导入商品（CSV）');
        $this->get('/admin/products/export/products')->assertOk();
        $this->post('/admin/products/import', ['type' => 'products', 'file' => UploadedFile::fake()->createWithContent('p.csv', "sku\n")])->assertForbidden();

        $this->as(['products.import']);
        $this->get('/admin/products')->assertDontSee('导出商品（CSV）')->assertSee('导入商品（CSV）');
        $this->get('/admin/products/export/products')->assertForbidden();
    }

    /**
     * @return iterable<string, array{string, class-string, string}>
     */
    public static function crudModules(): iterable
    {
        yield 'categories' => ['categories', Category::class, 'categories'];
        yield 'brands' => ['brands', Brand::class, 'brands'];
        yield 'coupons' => ['coupons', Coupon::class, 'coupons'];
        yield 'shipping zones' => ['shipping-zones', ShippingZone::class, 'shipping_zones'];
        yield 'tax rates' => ['tax-rates', TaxRate::class, 'tax_rates'];
        yield 'pages' => ['pages', Page::class, 'pages'];
        yield 'reply templates' => ['reply-templates', ReplyTemplate::class, 'settings'];
    }

    /**
     * @param  class-string<Model>  $model
     */
    #[DataProvider('crudModules')]
    public function test_view_only_edit_pages_are_read_only(string $path, string $model, string $module): void
    {
        $record = $model::factory()->create();
        $this->as(["{$module}.view"]);

        $this->get("/admin/{$path}")->assertOk()->assertSee('title="查看"', false);
        $this->get("/admin/{$path}/{$record->id}/edit")
            ->assertOk()
            ->assertSee('只读：')
            ->assertSee('<fieldset disabled', false);
        $this->get("/admin/{$path}/create")->assertForbidden();
        $this->put("/admin/{$path}/{$record->id}", [])->assertForbidden();
        $this->delete("/admin/{$path}/{$record->id}")->assertForbidden();
        $this->assertModelExists($record);
    }

    public function test_order_actions_follow_their_own_permissions(): void
    {
        Mail::fake();
        $order = $this->placeTestOrder();
        app(OrderService::class)->markPaid($order, 'fake', 'r-1', $order->total, 'USD');
        $this->as(['orders.view', 'orders.refund']);

        $this->get("/admin/orders/{$order->id}")
            ->assertOk()
            ->assertSee('记录退款')
            ->assertDontSee('标记为已发货')
            ->assertDontSee('取消订单');

        $this->post("/admin/orders/{$order->id}/ship")->assertForbidden();
        $this->post("/admin/orders/{$order->id}/cancel")->assertForbidden();
        $this->post("/admin/orders/{$order->id}/refund")->assertRedirect();
        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
    }

    public function test_recording_payments_needs_its_own_permission(): void
    {
        Mail::fake();
        $order = $this->placeTestOrder(gateway: 'bank_transfer');
        $payment = ['amount' => '10.00', 'received_at' => now()->toDateString()];

        $this->as(['orders.view', 'orders.confirm_payment']);
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('收款记录')->assertDontSee("'record-payment'", false);
        $this->post("/admin/orders/{$order->id}/payments", $payment)->assertForbidden();

        $this->as(['orders.record_payment']);
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee("'record-payment'", false)->assertDontSee('确认收到银行转账');
        $this->post("/admin/orders/{$order->id}/payments", $payment)->assertRedirect();
        $this->assertSame(1000, $order->fresh()->amount_paid);

        $this->as(['roles.create']);
        $this->get('/admin/roles/create')->assertOk()->assertSee('登记收款（订金、尾款）');
    }

    public function test_creating_and_editing_orders_needs_its_own_permission(): void
    {
        Mail::fake();
        Storage::fake('public');
        $this->seed(DemoLedSeeder::class);
        $cabinet = Product::query()->where('sku', 'ISR-P4.81-500x500')->sole();
        $quote = Quote::fromScreenQuote(app(QuoteCalculator::class)->forSize($cabinet, 2, 3), null, '127.0.0.1', 'Test');
        $order = $this->placeTestOrder(gateway: 'bank_transfer');
        $order->update(['source' => Order::SOURCE_ADMIN, 'expires_at' => null]);
        $createUrl = route('admin.orders.create');
        $fromQuoteUrl = route('admin.orders.create', ['quote' => $quote->id]);
        $editUrl = route('admin.orders.edit', $order);

        $this->as(['orders.view', 'quotes.view']);
        $this->get('/admin/orders')->assertOk()->assertDontSee($createUrl, false);
        $this->get("/admin/quotes/{$quote->id}")->assertOk()->assertDontSee($fromQuoteUrl, false)->assertDontSee('生成订单');
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertDontSee($editUrl, false);
        $this->get($createUrl)->assertForbidden();
        $this->get($fromQuoteUrl)->assertForbidden();
        $this->post('/admin/orders', [])->assertForbidden();
        $this->get($editUrl)->assertForbidden();
        $this->put("/admin/orders/{$order->id}", [])->assertForbidden();
        $this->get(route('admin.orders.lookup.products', ['q' => 'cabinet']))->assertForbidden();
        $this->get(route('admin.orders.lookup.customers', ['q' => 'jane']))->assertForbidden();

        $this->as(['orders.create', 'quotes.view']);
        $this->get('/admin/orders')->assertOk()->assertSee($createUrl, false)->assertSee('新建订单');
        $this->get("/admin/quotes/{$quote->id}")->assertOk()->assertSee($fromQuoteUrl, false)->assertSee('生成订单');
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee($editUrl, false);
        $this->get($fromQuoteUrl)->assertOk();
        $this->get($editUrl)->assertOk();

        // 从报价单生成订单还要能查看报价单
        $this->as(['orders.create']);
        $this->get($createUrl)->assertOk();
        $this->get($fromQuoteUrl)->assertForbidden();
        $this->post('/admin/orders', ['quote_id' => $quote->id])->assertForbidden();
    }

    public function test_customer_password_reset_needs_its_own_permission(): void
    {
        $customer = User::factory()->create();
        $this->as(['customers.view']);

        $this->get("/admin/customers/{$customer->id}")->assertOk()->assertDontSee('发送重置密码邮件');
        $this->post("/admin/customers/{$customer->id}/password-reset")->assertForbidden();
    }

    public function test_reviews_can_be_moderated_without_deleting(): void
    {
        $review = ProductReview::factory()->create();
        $this->as(['reviews.moderate']);

        $this->get('/admin/reviews')->assertSee('批量通过')->assertDontSee('批量删除');
        $this->post("/admin/reviews/{$review->id}/approve")->assertRedirect();
        $this->delete("/admin/reviews/{$review->id}")->assertForbidden();
        $this->post('/admin/reviews/bulk/delete', ['ids' => [$review->id]])->assertForbidden();
    }

    public function test_view_only_media_access_cannot_upload_change_or_delete(): void
    {
        Storage::fake('public');
        $file = app(MediaLibrary::class)->store(UploadedFile::fake()->image('a.jpg'));
        $this->as(['media.view']);

        $this->get('/admin/file-manager')->assertOk()->assertDontSee('上传文件')->assertDontSee('新建文件夹');
        $this->getJson('/admin/media/files')->assertOk()->assertJsonCount(1, 'data');
        $this->post('/admin/media/files', ['files' => [UploadedFile::fake()->image('b.jpg')]], ['Accept' => 'application/json'])->assertForbidden();
        $this->post('/admin/media/editor-upload', ['file' => UploadedFile::fake()->image('c.jpg')], ['Accept' => 'application/json'])->assertForbidden();
        $this->patchJson("/admin/media/files/{$file->id}", ['name' => 'x'])->assertForbidden();
        $this->postJson('/admin/media/folders', ['name' => 'New'])->assertForbidden();
        $this->postJson('/admin/media/files/delete', ['ids' => [$file->id]])->assertForbidden();
        $this->assertModelExists($file);

        $this->as(['media.upload']);
        $this->post('/admin/media/files', ['files' => [UploadedFile::fake()->image('b.jpg')]], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson('/admin/media/files/delete', ['ids' => [$file->id]])->assertForbidden();
        $this->assertSame(2, MediaFile::query()->count());
    }

    public function test_settings_can_be_viewed_without_being_changed(): void
    {
        $this->as(['settings.view']);

        $this->get('/admin/store-settings')->assertOk()->assertSee('只读：')->assertDontSee('保存全部设置');
        $this->put('/admin/store-settings', ['low_stock_threshold' => 1])->assertForbidden();
    }

    public function test_the_sidebar_and_dashboard_follow_permissions(): void
    {
        $this->as(['orders.view', 'pages.view']);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('订单管理')
            ->assertSee('页面管理')
            ->assertDontSee('商品管理')
            ->assertDontSee('营业额')
            ->assertDontSee('待发货订单 <span', false)
            ->assertDontSee('低库存商品');

        $this->as(['reports.view']);
        $this->get('/admin')->assertSee('营业额')->assertDontSee('订单管理')->assertDontSee('访问统计');

        $this->as(['statistics.view']);
        $this->get('/admin')->assertSee('访问统计')->assertSee('今天的访客')->assertDontSee('营业额');
    }

    public function test_roles_without_any_permissions_only_see_the_dashboard(): void
    {
        $this->as([]);

        $this->get('/admin')->assertOk()->assertSee('仪表盘')->assertDontSee('订单管理');
        $this->get('/admin/orders')->assertForbidden();
        $this->get('/admin/file-manager')->assertForbidden();
    }
}
