<?php

namespace Tests\Feature\Catalog;

use App\Enums\AdminPermission;
use App\Enums\RolePreset;
use App\Enums\StockStatus;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductSpec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
    }

    public function test_only_the_ticked_fields_change(): void
    {
        $withSpec = ProductSpec::factory()->create(['led_type' => 'SMD2121', 'pixel_pitch' => '4.81'])->product;
        $plain = Product::factory()->create(['is_active' => true, 'lead_time' => 'Old lead time']);
        $plain->priceTiers()->create(['min_quantity' => 5, 'price' => 100]);
        $untouched = Product::factory()->create();

        $this->get('/admin/products')->assertSee('批量设置')->assertSee(route('admin.products.bulk-update'), false);

        $this->post('/admin/products/bulk-update', [
            'ids' => [$withSpec->id, $plain->id],
            'apply' => ['stock_status', 'pixel_pitch', 'cabinet_width', 'price_tiers'],
            'stock_status' => 'made_to_order',
            'pixel_pitch' => '3.91',
            'cabinet_width' => '500',
            'price_tiers' => '1:155;10:149',
            // Not ticked: ignored.
            'is_active' => '0',
            'lead_time' => 'New',
        ])->assertRedirect()->assertSessionHas('success', '已批量设置 2 个商品。');

        foreach ([$withSpec, $plain] as $product) {
            $product->refresh();
            $this->assertSame(StockStatus::MadeToOrder, $product->stock_status);
            $this->assertTrue($product->is_active);
            $this->assertSame('3.910', $product->spec->pixel_pitch);
            $this->assertSame(500, $product->spec->cabinet_width);
            $this->assertSame([[1, 15500], [10, 14900]], $product->priceTiers->map(fn ($t) => [$t->min_quantity, $t->price])->all());
        }

        $this->assertSame('SMD2121', $withSpec->spec->led_type, 'Other parameters are kept.');
        $this->assertSame('Old lead time', $plain->lead_time);
        $this->assertNull($untouched->fresh()->spec);
        $this->assertSame(StockStatus::InStock, $untouched->fresh()->stock_status);
    }

    public function test_clearing_tiers_and_switching_off(): void
    {
        $product = Product::factory()->create();
        $product->priceTiers()->create(['min_quantity' => 5, 'price' => 100]);

        $this->post('/admin/products/bulk-update', ['ids' => [$product->id], 'apply' => ['price_tiers', 'is_active'], 'price_tiers' => '', 'is_active' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, $product->priceTiers()->count());
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $product = Product::factory()->create();

        $this->post('/admin/products/bulk-update', ['ids' => [$product->id], 'apply' => []])->assertSessionHasErrorsIn('bulk', 'apply');
        $this->post('/admin/products/bulk-update', ['ids' => [$product->id], 'apply' => ['pixel_pitch', 'stock_status', 'price_tiers', 'environment'], 'pixel_pitch' => '', 'stock_status' => 'soon', 'price_tiers' => 'ten:5', 'environment' => 'moon'])
            ->assertSessionHasErrorsIn('bulk', ['pixel_pitch', 'stock_status', 'price_tiers', 'environment']);

        $this->assertNull($product->fresh()->spec);
    }

    public function test_requires_the_update_permission(): void
    {
        $product = Product::factory()->create();

        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::ProductsView, AdminPermission::ProductsDelete])->create(), 'admin');
        $this->get('/admin/products')->assertDontSee(route('admin.products.bulk-update'), false);
        $this->post('/admin/products/bulk-update', ['ids' => [$product->id], 'apply' => ['is_active'], 'is_active' => '0'])->assertForbidden();
        $this->assertTrue($product->fresh()->is_active);
    }
}
