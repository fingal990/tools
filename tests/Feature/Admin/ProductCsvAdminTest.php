<?php

namespace Tests\Feature\Admin;

use App\Enums\RolePreset;
use App\Models\Admin;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductCsvAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_can_export_and_import_from_the_product_list(): void
    {
        Storage::fake('local');
        $this->actingAs(Admin::factory()->role(RolePreset::Catalog)->create(), 'admin');
        Product::factory()->create(['sku' => 'RJ-1']);

        $this->get('/admin/products')->assertSee('导入 / 导出')->assertSee(route('admin.products.export', 'products'), false);

        $export = $this->get('/admin/products/export/products')->assertOk()
            ->assertDownload('products-'.now()->format('Y-m-d').'.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $export->streamedContent());
        $this->assertStringContainsString('RJ-1', $export->streamedContent());
        $this->get('/admin/products/export/variants')->assertOk();
        $this->get('/admin/products/export/secrets')->assertNotFound();

        $file = UploadedFile::fake()->createWithContent('products.csv', "sku,name,price\nNEW-1,Imported Product,15.00\n");
        $this->post('/admin/products/import', ['type' => 'products', 'file' => $file])
            ->assertRedirect('/admin/products')
            ->assertSessionHas('success', '导入完成：1 created, 0 updated.');

        $this->assertSame(1500, Product::query()->where('sku', 'NEW-1')->sole()->price);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_import_errors_are_listed(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $file = UploadedFile::fake()->createWithContent('products.csv', "sku,name,price\nBAD-1,Broken,not-a-price\n");
        $this->post('/admin/products/import', ['type' => 'products', 'file' => $file])->assertSessionHas('warning');

        $this->post('/admin/products/import', ['type' => 'products'])->assertSessionHasErrorsIn('import', 'file');
    }

    public function test_fulfillment_staff_cannot_import_or_export(): void
    {
        $this->actingAs(Admin::factory()->role(RolePreset::Fulfillment)->create(), 'admin');

        $this->get('/admin/products/export/products')->assertForbidden();
        $this->post('/admin/products/import', ['type' => 'products', 'file' => UploadedFile::fake()->createWithContent('p.csv', "sku\n")])->assertForbidden();
    }
}
